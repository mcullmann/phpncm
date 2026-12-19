<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Module;

use PhpIpam\Ncm\Catalog\Catalog;
use PhpIpam\Ncm\Catalog\ParameterDefinition;
use PhpIpam\Ncm\Condition\ConditionEvaluator;
use PhpIpam\Ncm\NcmException;
use PhpIpam\Ncm\Template\JsonTemplate;
use PhpIpam\Ncm\Template\TemplateRenderer;
use PhpIpam\Ncm\Xml\XmlLoader;

/**
 * Reads a module file, validates it against the XSD and checks it against the catalog:
 * known services, placeholders that exist, valid conditions and regexes.
 */
final class ModuleLoader
{
    /** Placeholders filled by the transport, not by the user. */
    public const RESERVED = ['username', 'password', 'api'];

    private readonly string $xsd;

    public function __construct(private readonly Catalog $catalog, ?string $xsd = null)
    {
        $this->xsd = $xsd ?? dirname(__DIR__, 2).'/schema/module-2.xsd';
    }

    public function load(string $file): Module
    {
        $doc = XmlLoader::load($file, $this->xsd);
        $module = $this->build($doc->documentElement, $file);
        $this->check($module);

        return $module;
    }

    private function build(\DOMElement $root, string $file): Module
    {
        $meta = XmlLoader::child($root, 'meta');
        $tested = [];
        foreach (XmlLoader::children($meta, 'tested') as $t) {
            $tested[] = [
                'model' => $t->getAttribute('model') ?: null,
                'firmware' => $t->getAttribute('firmware') ?: null,
                'protocol' => $t->getAttribute('protocol') ?: null,
                'note' => trim($t->textContent),
            ];
        }

        $services = [];
        foreach (XmlLoader::children($root, 'service') as $el) {
            $impl = $this->buildService($el);
            $services[$impl->serviceId] = $impl;
        }

        $tests = [];
        foreach (XmlLoader::children($root, 'test') as $el) {
            $tests[] = $this->buildTest($el);
        }

        $ssh = XmlLoader::child($root, 'ssh');
        $rest = XmlLoader::child($root, 'rest');

        return new Module(
            id: $root->getAttribute('id'),
            name: $root->getAttribute('name'),
            vendor: trim(XmlLoader::child($meta, 'vendor')->textContent),
            platform: trim(XmlLoader::child($meta, 'platform')->textContent),
            identification: $this->buildIdentification(XmlLoader::child($root, 'identify')),
            ssh: $ssh ? $this->buildSsh($ssh) : null,
            rest: $rest ? $this->buildRest($rest) : null,
            services: $services,
            tests: $tests,
            tested: $tested,
            file: $file,
        );
    }

    private function buildIdentification(\DOMElement $el): Identification
    {
        $pattern = static fn (?\DOMElement $e): ?string => $e?->getAttribute('pattern');
        $features = [];
        foreach (XmlLoader::children($el, 'feature') as $f) {
            $features[$f->getAttribute('name')] = $f->getAttribute('pattern');
        }

        return new Identification(
            sysObjectIds: array_map(static fn ($e) => $e->getAttribute('value'), XmlLoader::children($el, 'sysobjectid')),
            sysDescr: array_map(static fn ($e) => $e->getAttribute('pattern'), XmlLoader::children($el, 'sysdescr')),
            firmwarePattern: $pattern(XmlLoader::child($el, 'firmware')),
            modelPattern: $pattern(XmlLoader::child($el, 'model')),
            features: $features,
        );
    }

    private function buildSsh(\DOMElement $el): SshProfile
    {
        $cmds = static function (?\DOMElement $list): array {
            return $list ? array_map(Command::fromXml(...), XmlLoader::children($list, 'cmd')) : [];
        };
        $pager = XmlLoader::child($el, 'pager');

        return new SshProfile(
            prompt: XmlLoader::child($el, 'prompt')->getAttribute('pattern'),
            pager: $pager ? Expect::fromXml($pager) : null,
            login: array_map(Expect::fromXml(...), XmlLoader::children($el, 'login')),
            errors: array_map(static fn ($e) => $e->getAttribute('pattern'), XmlLoader::children($el, 'error')),
            sessionStart: $cmds(XmlLoader::child($el, 'session-start')),
            configEnter: $cmds(XmlLoader::child($el, 'config-enter')),
            configExit: $cmds(XmlLoader::child($el, 'config-exit')),
            save: $cmds(XmlLoader::child($el, 'save')),
            logout: $cmds(XmlLoader::child($el, 'logout')),
        );
    }

    private function buildRest(\DOMElement $el): RestProfile
    {
        $auth = XmlLoader::child($el, 'auth');
        $login = XmlLoader::child($auth, 'login');
        $logout = XmlLoader::child($auth, 'logout');

        return new RestProfile(
            apiVersions: array_map(static fn ($e) => [
                'when' => $e->hasAttribute('when') ? $e->getAttribute('when') : null,
                'value' => trim($e->textContent),
            ], XmlLoader::children($el, 'api')),
            base: trim(XmlLoader::child($el, 'base')->textContent),
            authType: $auth->getAttribute('type'),
            login: $login ? RequestTemplate::fromXml($login) : null,
            logout: $logout ? RequestTemplate::fromXml($logout) : null,
        );
    }

    private function buildService(\DOMElement $el): ServiceImplementation
    {
        $extra = [];
        foreach (XmlLoader::children($el, 'param') as $p) {
            $param = ParameterDefinition::fromXml($p);
            $extra[$param->name] = $param;
        }
        $variant = function (\DOMElement $v): Variant {
            $maps = [];
            foreach (XmlLoader::children($v, 'map') as $m) {
                $maps[$m->getAttribute('param')][$m->getAttribute('from')] = $m->getAttribute('to');
            }

            return new Variant(
                when: $v->hasAttribute('when') ? $v->getAttribute('when') : null,
                maps: $maps,
                commands: array_map(Command::fromXml(...), XmlLoader::children($v, 'cmd')),
                requests: array_map(RequestTemplate::fromXml(...), XmlLoader::children($v, 'request')),
            );
        };

        return new ServiceImplementation(
            serviceId: $el->getAttribute('id'),
            extraParameters: $extra,
            ssh: array_map($variant, XmlLoader::children($el, 'ssh')),
            rest: array_map($variant, XmlLoader::children($el, 'rest')),
        );
    }

    private function buildTest(\DOMElement $el): FixtureCase
    {
        $input = [];
        foreach (XmlLoader::children($el, 'input') as $i) {
            $input[$i->getAttribute('name')] = $i->textContent;
        }
        $requests = [];
        foreach (XmlLoader::children($el, 'expect-request') as $r) {
            $body = trim($r->textContent);
            $requests[] = [
                'method' => $r->getAttribute('method'),
                'path' => $r->getAttribute('path'),
                'body' => $body === '' ? null : json_decode($body, true, 64, JSON_THROW_ON_ERROR),
            ];
        }
        $error = XmlLoader::child($el, 'expect-error');
        $features = trim($el->getAttribute('features'));

        return new FixtureCase(
            name: $el->getAttribute('name'),
            service: $el->getAttribute('service'),
            protocol: $el->getAttribute('protocol'),
            input: $input,
            expectedCommands: array_map(static fn ($e) => $e->textContent, XmlLoader::children($el, 'expect')),
            expectedRequests: $requests,
            expectedError: $error?->textContent,
            firmware: $el->getAttribute('firmware') ?: null,
            model: $el->getAttribute('model') ?: null,
            features: $features === '' ? [] : preg_split('/[\s,]+/', $features),
        );
    }

    /** Semantic checks the XSD cannot express. */
    private function check(Module $m): void
    {
        $where = $m->file ?? $m->id;
        $conditions = new ConditionEvaluator;
        $cli = new TemplateRenderer;
        $json = new JsonTemplate;

        $regexes = [...$m->identification->sysDescr, ...array_values($m->identification->features)];
        foreach ([$m->identification->firmwarePattern, $m->identification->modelPattern] as $p) {
            if ($p !== null) {
                $regexes[] = $p;
            }
        }
        if ($m->ssh) {
            $regexes[] = $m->ssh->prompt;
            array_push($regexes, ...$m->ssh->errors);
            foreach ([$m->ssh->pager, ...$m->ssh->login] as $e) {
                if ($e) {
                    $regexes[] = $e->pattern;
                }
            }
        }
        foreach ($regexes as $r) {
            $this->checkRegex($r, $where);
        }

        $checkCommands = function (array $commands, array $known, string $ctx) use ($cli, $where): void {
            foreach ($commands as $c) {
                if ($c->expect !== null) {
                    $this->checkRegex($c->expect, $where);
                }
                try {
                    $unknown = array_diff($cli->placeholders($c->template), $known);
                } catch (NcmException $e) {
                    throw new NcmException("$where ($ctx): ".$e->getMessage(), 0, $e);
                }
                if ($unknown !== []) {
                    throw new NcmException("$where ($ctx): unknown placeholder {".implode('}, {', $unknown).'}');
                }
            }
        };

        if ($m->ssh) {
            foreach (['sessionStart', 'configEnter', 'configExit', 'save', 'logout'] as $part) {
                $checkCommands($m->ssh->{$part}, [], "ssh $part");
            }
        }
        if ($m->rest) {
            foreach ($m->rest->apiVersions as $api) {
                if ($api['when'] !== null) {
                    $this->checkCondition($conditions, $api['when'], $where);
                }
            }
            foreach ([$m->rest->login, $m->rest->logout] as $req) {
                if ($req) {
                    $this->checkRequest($json, $cli, $req, self::RESERVED, "$where (rest auth)");
                }
            }
        }

        foreach ($m->services as $id => $impl) {
            if (! $this->catalog->has($id)) {
                throw new NcmException("$where: service '$id' is not in the catalog");
            }
            $catalogParams = $this->catalog->get($id)->parameters;
            foreach (array_keys($impl->extraParameters) as $p) {
                if (isset($catalogParams[$p])) {
                    throw new NcmException("$where: service '$id' redefines catalog parameter '$p'");
                }
            }
            $known = [...array_keys($catalogParams), ...array_keys($impl->extraParameters)];
            if ($impl->ssh !== [] && $m->ssh === null) {
                throw new NcmException("$where: service '$id' has ssh variants but the module has no <ssh> section");
            }
            if ($impl->rest !== [] && $m->rest === null) {
                throw new NcmException("$where: service '$id' has rest variants but the module has no <rest> section");
            }
            foreach ([...$impl->ssh, ...$impl->rest] as $variant) {
                if ($variant->when !== null) {
                    $this->checkCondition($conditions, $variant->when, $where);
                }
                foreach (array_keys($variant->maps) as $p) {
                    if (! in_array($p, $known, true)) {
                        throw new NcmException("$where: service '$id' maps unknown parameter '$p'");
                    }
                }
                $checkCommands($variant->commands, $known, "service $id");
                foreach ($variant->requests as $req) {
                    $this->checkRequest($json, $cli, $req, [...$known, 'api'], "$where (service $id)");
                }
            }
        }

        foreach ($m->tests as $t) {
            if (! isset($m->services[$t->service])) {
                throw new NcmException("$where: test '{$t->name}' uses service '{$t->service}' that the module does not implement");
            }
        }
    }

    /** @param list<string> $known */
    private function checkRequest(JsonTemplate $json, TemplateRenderer $cli, RequestTemplate $req, array $known, string $ctx): void
    {
        $used = $cli->placeholders($req->path);
        if ($req->body !== null && trim($req->body) !== '') {
            if (json_decode($req->body) === null && json_last_error() !== JSON_ERROR_NONE) {
                throw new NcmException("$ctx: body of {$req->method} {$req->path} is not valid JSON");
            }
            $used = [...$used, ...$json->placeholders($req->body)];
        }
        $unknown = array_diff($used, $known);
        if ($unknown !== []) {
            throw new NcmException("$ctx: unknown placeholder {".implode('}, {', $unknown).'}');
        }
    }

    private function checkCondition(ConditionEvaluator $c, string $condition, string $where): void
    {
        try {
            $c->check($condition);
        } catch (NcmException|\InvalidArgumentException $e) {
            throw new NcmException("$where: invalid condition '$condition': ".$e->getMessage(), 0, $e);
        }
    }

    private function checkRegex(string $regex, string $where): void
    {
        if (@preg_match($regex, '') === false) {
            throw new NcmException("$where: invalid regular expression $regex");
        }
    }
}
