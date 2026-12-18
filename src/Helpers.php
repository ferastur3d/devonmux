<?php
declare(strict_types=1);

final class Lang {
    public string $code = 'es';
    private array $fallback = [];
    private array $strings = [];

    public function __construct(string $code = 'es') {
        $this->fallback = $this->loadFile('es');
        $clean = preg_replace('/[^a-z0-9_-]/i', '', $code) ?: 'es';
        $loaded = $this->loadFile($clean);
        if (!empty($loaded)) {
            $this->code = $clean;
            $this->strings = array_merge($this->fallback, $loaded);
        } else {
            $this->code = 'es';
            $this->strings = $this->fallback;
        }
    }

    private function loadFile(string $code): array {
        $file = LANG_DIR . '/' . $code . '.json';
        if (!is_file($file)) return [];
        $data = json_decode((string)@file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    public function t(string $key, array $vars = []): string {
        $txt = (string)($this->strings[$key] ?? $this->fallback[$key] ?? $key);
        foreach ($vars as $k => $v) {
            $txt = str_replace('{' . $k . '}', (string)$v, $txt);
        }
        return $txt;
    }

    public function all(): array {
        $out = [];
        foreach ($this->strings as $k => $v) {
            if ($k !== '_meta' && is_string($v)) $out[$k] = $v;
        }
        return $out;
    }

    public static function available(): array {
        $out = [];
        foreach (glob(LANG_DIR . '/*.json') ?: [] as $f) {
            $d = json_decode((string)@file_get_contents($f), true);
            $meta = is_array($d['_meta'] ?? null) ? $d['_meta'] : [];
            $code = (string)($meta['code'] ?? basename($f, '.json'));
            $out[] = ['code' => $code, 'name' => (string)($meta['name'] ?? $code)];
        }
        usort($out, fn($a, $b) => strcmp($a['name'], $b['name']));
        return $out;
    }

    public static function installPack(string $json): string {
        $d = json_decode($json, true);
        if (!is_array($d) || empty($d['_meta']['code'])) {
            throw new InvalidArgumentException('Missing _meta.code');
        }
        if (!is_dir(LANG_DIR)) @mkdir(LANG_DIR, 0755, true);
        $code = preg_replace('/[^a-z0-9_-]/i', '', (string)$d['_meta']['code']);
        if ($code === '') throw new InvalidArgumentException('Invalid code');
        file_put_contents(LANG_DIR . '/' . $code . '.json', json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return $code;
    }
}

function __(string $key, array $vars = []): string {
    global $L;
    return $L->t($key, $vars);
}

function dmxPublicHost(): string {
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
    $host = preg_replace('/[^a-z0-9.\-:]/', '', $host) ?? '';
    return $host !== '' ? $host : 'localhost';
}

function dmxMaskInternalPaths(mixed $value, ?string $key = null): mixed {
    if ($key === 'content' || $key === 'lines') return $value;
    if (is_array($value)) {
        $out = [];
        foreach ($value as $k => $v) {
            $out[is_string($k) ? (string)dmxMaskInternalPaths($k) : $k] = dmxMaskInternalPaths($v, is_string($k) ? $k : null);
        }
        return $out;
    }
    if (!is_string($value) || $value === '') return $value;
    $host = dmxPublicHost();
    $roots = [];
    if (defined('PROJECTS_ROOT')) {
        $roots[] = PROJECTS_ROOT;
        $roots[] = dirname(PROJECTS_ROOT);
    }
    if (defined('ADMIN_PATH_NORM')) $roots[] = ADMIN_PATH_NORM;
    $roots = array_values(array_unique(array_filter($roots)));
    usort($roots, static fn($a, $b) => strlen((string)$b) <=> strlen((string)$a));
    foreach ($roots as $root) {
        $norm = rtrim(str_replace('\\', '/', (string)$root), '/');
        if ($norm === '' || $norm === '/') continue;
        $value = str_replace([$norm . '/', $norm], [$host . '/', $host], $value);
        $win = str_replace('/', '\\', $norm);
        $value = str_replace([$win . '\\', $win], [$host . '/', $host], $value);
    }
    return $value;
}

function dmxUnmaskPublicPath(string $value): string {
    if (!defined('PROJECTS_ROOT')) return $value;
    $v = trim($value);
    if (str_contains($v, '..')) return $value;
    if (preg_match('#^(?:https?://)?' . preg_quote(dmxPublicHost(), '#') . '(/.*)?$#i', $v, $m)) {
        return PROJECTS_ROOT . ($m[1] ?? '');
    }
    if (preg_match('#^/([^/]+)(/.*)?$#', $v, $m) && is_dir(PROJECTS_ROOT . '/' . $m[1])) {
        return PROJECTS_ROOT . $v;
    }
    return $value;
}

function dmxStartOutputMasker(): void {
    ob_start(static function (string $buffer): string {
        foreach (headers_list() as $h) {
            if (preg_match('/^Content-Type:\s*(image\/|application\/(octet-stream|zip|pdf))/i', $h)) {
                return $buffer;
            }
        }
        $trim = ltrim($buffer);
        if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
            $decoded = json_decode($buffer, true);
            if (is_array($decoded)) {
                $encoded = json_encode(dmxMaskInternalPaths($decoded), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                if (is_string($encoded)) return $encoded;
            }
        }
        $host = dmxPublicHost();
        $roots = [];
        if (defined('PROJECTS_ROOT')) {
            $roots[] = PROJECTS_ROOT;
            $roots[] = dirname(PROJECTS_ROOT);
        }
        if (defined('ADMIN_PATH_NORM')) $roots[] = ADMIN_PATH_NORM;
        $roots = array_values(array_unique(array_filter($roots)));
        usort($roots, static fn($a, $b) => strlen((string)$b) <=> strlen((string)$a));
        foreach ($roots as $root) {
            $norm = rtrim(str_replace('\\', '/', (string)$root), '/');
            if ($norm === '' || $norm === '/') continue;
            $esc = str_replace('/', '\\/', $norm);
            $buffer = str_replace([$norm . '/', $norm, $esc . '\\/', $esc], [$host . '/', $host, $host . '/', $host], $buffer);
        }
        return $buffer;
    });
}

function jsonOk(array $data = []): never {
    header('Content-Type: application/json; charset=utf-8');
    $data = dmxMaskInternalPaths($data);
    echo json_encode(array_merge(['success' => true], $data), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function jsonFail(string $error, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    $error = (string)dmxMaskInternalPaths($error);
    echo json_encode(['success' => false, 'error' => $error], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
