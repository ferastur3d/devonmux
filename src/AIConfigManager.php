<?php
declare(strict_types=1);

final class AIConfigManager {
    private const NON_CHAT_REGEX = '/(tts|transcribe|lyria|nano[-_ ]?banana|embedding|robotics|computer[-_ ]?use|deep[-_ ]?research|antigravity|veo-|imagen-|audio|live)/i';

    public function __construct(private PDO $db, private string $catalogPath) {
        $this->ensureCatalog();
    }

    private function ensureCatalog(): void {
        $dir = dirname($this->catalogPath);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n");
        }
        $default = [
            'providers' => [
                'ollama'   => ['name' => 'Ollama (IA Local)', 'api_url' => 'https://ollama.com/', 'endpoint' => 'http://127.0.0.1:11434/v1', 'ctx_tokens' => 4096, 'is_local' => true, 'active' => true, 'system_keys' => ['default' => '']],
                'lmstudio' => ['name' => 'LM Studio (IA Local)', 'api_url' => 'https://lmstudio.ai/', 'endpoint' => 'http://127.0.0.1:1234/v1', 'ctx_tokens' => 4096, 'is_local' => true, 'active' => true, 'system_keys' => ['default' => '']],
                'gemini'   => ['name' => 'Google Gemini', 'api_url' => 'https://aistudio.google.com/api-keys', 'active' => true, 'system_keys' => ['default' => '', 'image' => '']],
                'openai'   => ['name' => 'OpenAI GPT', 'api_url' => 'https://platform.openai.com/api-keys', 'active' => true, 'system_keys' => ['default' => '', 'image' => '']],
                'claude'   => ['name' => 'Anthropic Claude', 'api_url' => 'https://console.anthropic.com/settings/keys', 'active' => true, 'system_keys' => ['default' => '']],
                'xai'      => ['name' => 'xAI (Grok)', 'api_url' => 'https://console.x.ai/', 'active' => true, 'system_keys' => ['default' => '', 'image' => '']],
            ]
        ];
        if (!is_file($this->catalogPath)) {
            @file_put_contents($this->catalogPath, json_encode($default, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return;
        }
        $cur = json_decode((string)@file_get_contents($this->catalogPath), true);
        if (!is_array($cur) || !is_array($cur['providers'] ?? null)) {
            $cur = ['providers' => []];
            $changed = true;
        } else {
            $changed = false;
        }
        foreach ($default['providers'] as $k => $v) {
            if (!isset($cur['providers'][$k])) {
                $cur['providers'][$k] = $v;
                $changed = true;
            } elseif (!empty($v['is_local']) && !isset($cur['providers'][$k]['ctx_tokens'])) {
                $cur['providers'][$k]['ctx_tokens'] = 4096;
                $changed = true;
            }
        }
        if ($changed) {
            @file_put_contents($this->catalogPath, json_encode($cur, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }
    }

    public function getCatalog(): array {
        $this->ensureCatalog();
        $raw = @file_get_contents($this->catalogPath);
        return $raw ? (json_decode($raw, true) ?: []) : [];
    }

    public function saveCatalog(array $data): bool {
        return (bool)@file_put_contents($this->catalogPath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    public function getCredential(string $provider, string $keyType, int $userId): string {
        try {
            $stmt = $this->db->prepare("SELECT ai_personal_config FROM user_settings WHERE user_id = ?");
            $stmt->execute([$userId]);
            $json = $stmt->fetchColumn();
            if ($json) {
                $uCfg = json_decode((string)$json, true);
                if (!empty($uCfg[$provider][$keyType])) {
                    $dec = Security::decrypt((string)$uCfg[$provider][$keyType]);
                    if ($dec !== '') return $dec;
                }
            }
        } catch (Throwable $e) {}

        $cat = $this->getCatalog();
        foreach ([$keyType, 'default'] as $kt) {
            if (!empty($cat['providers'][$provider]['system_keys'][$kt])) {
                $dec = Security::decrypt((string)$cat['providers'][$provider]['system_keys'][$kt]);
                if ($dec !== '') return $dec;
            }
        }
        if (!empty($cat['providers'][$provider]['is_local'])) {
            return 'local-no-key';
        }
        throw new RuntimeException("No active API key configured for {$provider} ({$keyType}).");
    }

    public function getEndpoint(string $provider): string {
        $cat = $this->getCatalog();
        $ep = rtrim(trim((string)($cat['providers'][$provider]['endpoint'] ?? '')), '/');
        if ($ep === '') {
            return $provider === 'ollama' ? 'http://127.0.0.1:11434/v1' : 'http://127.0.0.1:1234/v1';
        }
        if (!str_ends_with($ep, '/v1')) $ep .= '/v1';
        return $ep;
    }

    public function getContextLimitChars(string $provider): int {
        $cat = $this->getCatalog();
        $tokens = (int)($cat['providers'][$provider]['ctx_tokens'] ?? 4096);
        if ($tokens < 1024) $tokens = 1024;
        return (int)max(2500, ($tokens * 3) - 2200);
    }

    public function getConfiguredProviders(int $userId = 1): array {
        $cat = $this->getCatalog();
        $out = [];
        foreach ($cat['providers'] ?? [] as $pk => $pv) {
            if (!empty($pv['is_local'])) {
                $cnt = (int)$this->db->query("SELECT COUNT(*) FROM ai_models WHERE provider = " . $this->db->quote((string)$pk))->fetchColumn();
                if ($cnt > 0) $out[] = $pk;
            } else {
                $decDef = !empty($pv['system_keys']['default']) ? Security::decrypt((string)$pv['system_keys']['default']) : '';
                $decImg = !empty($pv['system_keys']['image']) ? Security::decrypt((string)$pv['system_keys']['image']) : '';
                if ($decDef !== '' || $decImg !== '') $out[] = $pk;
            }
        }
        return $out;
    }

    public function getModels(string $type = 'chat', bool $onlyActive = true, int $userId = 1): array {
        try {
            $configured = $this->getConfiguredProviders($userId);
            if (empty($configured)) return [];
            $in = implode(',', array_map(fn($p) => $this->db->quote((string)$p), $configured));
            $sql = "SELECT * FROM ai_models WHERE provider IN ({$in}) AND " . ($type === 'image' ? "type = 'image'" : "(type = 'chat' OR type IS NULL)");
            if ($onlyActive) $sql .= " AND is_active = 1";
            $sql .= " ORDER BY is_active DESC, priority ASC, provider ASC, name ASC";
            $rows = $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if ($type === 'chat') {
                $rows = array_values(array_filter($rows, fn($r) => !preg_match(self::NON_CHAT_REGEX, ($r['model_id'] ?? '') . ' ' . ($r['name'] ?? ''))));
            }
            return $rows;
        } catch (Throwable $e) {
            return [];
        }
    }

    public function syncModelsFromAPI(string $provider, int $userId, int $defaultActive = 1): array {
        $cat = $this->getCatalog();
        $isLocal = !empty($cat['providers'][$provider]['is_local']);
        $apiKey = $this->getCredential($provider, 'default', $userId);
        $modelsFound = [];

        if ($provider === 'gemini') {
            $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models?key=" . urlencode($apiKey));
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
            $res = curl_exec($ch);
            $curlErr = curl_error($ch);
            $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($res === false) throw new RuntimeException('Error cURL en Gemini: ' . ($curlErr ?: 'sin respuesta'));
            $data = json_decode((string)$res, true);
            if ($http !== 200) throw new RuntimeException('Gemini: ' . ($data['error']['message'] ?? "HTTP {$http}"));

            foreach ($data['models'] ?? [] as $m) {
                $methods = $m['supportedGenerationMethods'] ?? [];
                if (!empty($methods) && !in_array('generateContent', $methods, true)) continue;
                $mId = str_replace('models/', '', (string)$m['name']);
                $mName = (string)($m['displayName'] ?? $mId);
                if (preg_match(self::NON_CHAT_REGEX, $mId . ' ' . $mName)) {
                    if (!str_contains(mb_strtolower($mId), 'image')) continue;
                }
                $type = str_contains(mb_strtolower($mName . ' ' . $mId), 'image') ? 'image' : 'chat';
                $modelsFound[] = ['id' => $mId, 'name' => $mName, 'type' => $type];
            }
        } elseif ($provider === 'openai') {
            $ch = curl_init("https://api.openai.com/v1/models");
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ["Authorization: Bearer {$apiKey}"]]);
            $res = curl_exec($ch);
            $curlErr = curl_error($ch);
            $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($res === false) throw new RuntimeException('Error cURL en OpenAI: ' . ($curlErr ?: 'sin respuesta'));
            $data = json_decode((string)$res, true);
            if ($http !== 200) throw new RuntimeException('OpenAI: ' . ($data['error']['message'] ?? "HTTP {$http}"));

            foreach ($data['data'] ?? [] as $m) {
                $mId = (string)$m['id'];
                if (preg_match('/(audio|realtime|tts|transcribe|search|embedding|moderation|whisper)/i', $mId)) continue;
                if (str_starts_with($mId, 'gpt-') || str_starts_with($mId, 'o1') || str_starts_with($mId, 'o3') || str_starts_with($mId, 'o4') || str_starts_with($mId, 'dall-e') || str_contains(mb_strtolower($mId), 'image')) {
                    $type = (str_contains(mb_strtolower($mId), 'image') || str_starts_with($mId, 'dall-e')) ? 'image' : 'chat';
                    $modelsFound[] = ['id' => $mId, 'name' => $mId, 'type' => $type];
                }
            }
        } elseif ($provider === 'claude') {
            $ch = curl_init("https://api.anthropic.com/v1/models");
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ["x-api-key: {$apiKey}", "anthropic-version: 2023-06-01"]]);
            $res = curl_exec($ch);
            $curlErr = curl_error($ch);
            $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($res === false) throw new RuntimeException('Error cURL en Claude: ' . ($curlErr ?: 'sin respuesta'));
            $data = json_decode((string)$res, true);
            if ($http === 401 || $http === 403) {
                throw new RuntimeException('Claude: ' . ($data['error']['message'] ?? "API Key inválida (HTTP {$http})"));
            }
            if ($http === 200 && !empty($data['data'])) {
                foreach ($data['data'] as $m) {
                    $mId = (string)($m['id'] ?? '');
                    if ($mId !== '') $modelsFound[] = ['id' => $mId, 'name' => (string)($m['display_name'] ?? $mId), 'type' => 'chat'];
                }
            } else {
                $modelsFound = [
                    ['id' => 'claude-3-7-sonnet-20250219', 'name' => 'Claude 3.7 Sonnet', 'type' => 'chat'],
                    ['id' => 'claude-3-5-sonnet-20241022', 'name' => 'Claude 3.5 Sonnet', 'type' => 'chat'],
                    ['id' => 'claude-3-5-haiku-20241022', 'name' => 'Claude 3.5 Haiku', 'type' => 'chat'],
                ];
            }
        } elseif ($provider === 'xai') {
            $ch = curl_init("https://api.x.ai/v1/models");
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ["Authorization: Bearer {$apiKey}"]]);
            $res = curl_exec($ch);
            $curlErr = curl_error($ch);
            $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($res === false) throw new RuntimeException('Error cURL en xAI: ' . ($curlErr ?: 'sin respuesta'));
            $data = json_decode((string)$res, true);
            if ($http === 401 || $http === 403) {
                throw new RuntimeException('xAI: ' . ($data['error'] ?? "API Key inválida (HTTP {$http})"));
            }
            if ($http === 200 && !empty($data['data'])) {
                foreach ($data['data'] as $m) {
                    $mId = (string)($m['id'] ?? '');
                    if ($mId !== '') $modelsFound[] = ['id' => $mId, 'name' => $mId, 'type' => str_contains(mb_strtolower($mId), 'image') ? 'image' : 'chat'];
                }
            } else {
                $modelsFound = [
                    ['id' => 'grok-2-latest', 'name' => 'Grok 2 Latest', 'type' => 'chat'],
                    ['id' => 'grok-2-image', 'name' => 'Grok 2 Image', 'type' => 'image'],
                ];
            }
        } elseif ($isLocal) {
            $ep = $this->getEndpoint($provider);
            $headers = ($apiKey !== '' && $apiKey !== 'local-no-key') ? ["Authorization: Bearer {$apiKey}"] : [];
            $ch = curl_init($ep . '/models');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => $headers]);
            $res = curl_exec($ch);
            $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($http === 200 && $data = json_decode((string)$res, true)) {
                foreach ($data['data'] ?? [] as $m) {
                    $mId = (string)($m['id'] ?? '');
                    if ($mId !== '') $modelsFound[] = ['id' => $mId, 'name' => $mId, 'type' => 'chat'];
                }
            }
            if (empty($modelsFound) && $provider === 'ollama') {
                $baseOllama = preg_replace('#/v1$#', '', $ep);
                $ch2 = curl_init($baseOllama . '/api/tags');
                curl_setopt_array($ch2, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8]);
                $res2 = curl_exec($ch2);
                $http2 = (int)curl_getinfo($ch2, CURLINFO_HTTP_CODE);
                curl_close($ch2);
                if ($http2 === 200 && $data2 = json_decode((string)$res2, true)) {
                    foreach ($data2['models'] ?? [] as $m) {
                        $mId = (string)($m['name'] ?? '');
                        if ($mId !== '') $modelsFound[] = ['id' => $mId, 'name' => $mId, 'type' => 'chat'];
                    }
                }
            }
            if (empty($modelsFound)) {
                throw new RuntimeException("No se pudo obtener modelos de {$provider} en {$ep}. Asegúrate de tener el servidor local encendido.");
            }
        }

        if (!empty($modelsFound)) {
            $stmt = $this->db->prepare("INSERT INTO ai_models (provider, model_id, name, type, priority, is_active, updated_at) VALUES (?, ?, ?, ?, 10, ?, NOW()) ON DUPLICATE KEY UPDATE name = VALUES(name), type = VALUES(type), updated_at = NOW()");
            foreach ($modelsFound as $mod) {
                $stmt->execute([$provider, $mod['id'], $mod['name'], $mod['type'], $defaultActive]);
            }
        }
        return $modelsFound;
    }

    public function callChatCascade(int $userId, string $systemPrompt, string $userPrompt, array $history = [], string $preferredModel = 'auto', bool $jsonMode = false): array {
        $configured = $this->getConfiguredProviders($userId);
        if (empty($configured)) {
            throw new RuntimeException('No hay ningún proveedor IA con clave API o servidor local configurado.');
        }
        $systemPrompt = (string)dmxMaskInternalPaths($systemPrompt);
        $userPrompt = (string)dmxMaskInternalPaths($userPrompt);
        $history = json_decode((string)dmxMaskInternalPaths(json_encode($history, JSON_UNESCAPED_SLASHES)), true) ?: $history;

        $cat = $this->getCatalog();
        $in = implode(',', array_map(fn($p) => $this->db->quote((string)$p), $configured));

        $modelsToTry = [];
        if ($preferredModel !== 'auto' && $preferredModel !== '') {
            $stmt = $this->db->prepare("SELECT provider, model_id FROM ai_models WHERE model_id = ? AND provider IN ({$in}) LIMIT 1");
            $stmt->execute([$preferredModel]);
            if ($r = $stmt->fetch(PDO::FETCH_ASSOC)) $modelsToTry[] = $r;
        }
        foreach ($this->db->query("SELECT provider, model_id FROM ai_models WHERE is_active = 1 AND provider IN ({$in}) AND (type = 'chat' OR type IS NULL) ORDER BY priority ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC) as $a) {
            if (preg_match(self::NON_CHAT_REGEX, (string)$a['model_id'])) continue;
            $dup = false;
            foreach ($modelsToTry as $m) if ($m['model_id'] === $a['model_id']) { $dup = true; break; }
            if (!$dup) $modelsToTry[] = $a;
        }

        $modelsToTry = array_slice($modelsToTry, 0, 5);
        $startedAt = microtime(true);
        $errors = [];
        foreach ($modelsToTry as $cand) {
            if ((microtime(true) - $startedAt) > 220) {
                $errors[] = 'Límite de tiempo total de cascada alcanzado (220s).';
                break;
            }
            $prov = $cand['provider'];
            $mId = $cand['model_id'];
            $isLocal = !empty($cat['providers'][$prov]['is_local']);
            try {
                $key = $this->getCredential($prov, 'default', $userId);
                $useSys  = $systemPrompt;
                $useUser = $userPrompt;
                $useHist = $history;

                if ($isLocal) {
                    $maxChars = $this->getContextLimitChars($prov);
                    $useHist = array_slice($history, -2);
                    foreach ($useHist as &$hm) {
                        $hm['message'] = mb_substr((string)$hm['message'], 0, 900);
                    }
                    unset($hm);
                    $useSys = mb_substr($systemPrompt, 0, 2200);
                    $budget = max(1500, $maxChars - mb_strlen($useSys) - 1800);
                    if (mb_strlen($useUser) > $budget) {
                        $useUser = mb_substr($useUser, 0, $budget) . "\n\n[CONTEXTO RECORTADO PARA IA LOCAL ({$maxChars} chars max). Si necesitas leer un archivo concreto pídelo con <<<REQUEST_FILE:ruta>>>]";
                    }
                }

                $ans = '';
                if ($prov === 'gemini') {
                    $contents = [];
                    foreach ($useHist as $msg) $contents[] = ['role' => ($msg['sender'] === 'user' ? 'user' : 'model'), 'parts' => [['text' => $msg['message']]]];
                    $contents[] = ['role' => 'user', 'parts' => [['text' => $useUser]]];
                    $payload = ['systemInstruction' => ['parts' => [['text' => $useSys]]], 'contents' => $contents];
                    if ($jsonMode) $payload['generationConfig'] = ['responseMimeType' => 'application/json'];
                    $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/{$mId}:generateContent?key=" . urlencode($key));
                    curl_setopt_array($ch, [
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_POST => true,
                        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                        CURLOPT_CONNECTTIMEOUT => 5,
                        CURLOPT_TIMEOUT => 35,
                        CURLOPT_NOSIGNAL => true
                    ]);
                    $res = curl_exec($ch);
                    $curlError = curl_error($ch);
                    $curlErrno = curl_errno($ch);
                    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);

                    if ($res === false) throw new RuntimeException("Error cURL {$curlErrno}: " . ($curlError ?: 'No se pudo conectar con Gemini'));
                    $data = json_decode((string)$res, true);
                    if ($code < 200 || $code >= 300) {
                        $apiError = is_array($data) ? (string)($data['error']['message'] ?? '') : '';
                        throw new RuntimeException("HTTP {$code}: " . ($apiError !== '' ? $apiError : substr((string)$res, 0, 500)));
                    }
                    $ans = trim((string)($data['candidates'][0]['content']['parts'][0]['text'] ?? ''));
                    if ($ans === '') throw new RuntimeException('Gemini respondió HTTP 200 pero sin texto.');
                } elseif ($prov === 'openai' || $prov === 'xai' || $isLocal) {
                    $url = match ($prov) {
                        'openai' => 'https://api.openai.com/v1/chat/completions',
                        'xai'    => 'https://api.x.ai/v1/chat/completions',
                        default  => $this->getEndpoint($prov) . '/chat/completions',
                    };
                    $msgs = [['role' => 'system', 'content' => $useSys]];
                    foreach ($useHist as $msg) $msgs[] = ['role' => ($msg['sender'] === 'user' ? 'user' : 'assistant'), 'content' => $msg['message']];
                    $msgs[] = ['role' => 'user', 'content' => $useUser];
                    $payload = ['model' => $mId, 'messages' => $msgs];
                    if ($jsonMode && !$isLocal) $payload['response_format'] = ['type' => 'json_object'];
                    $hdrs = ['Content-Type: application/json'];
                    if ($key !== '' && $key !== 'local-no-key') $hdrs[] = "Authorization: Bearer {$key}";
                    $ch = curl_init($url);
                    curl_setopt_array($ch, [
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_POST => true,
                        CURLOPT_HTTPHEADER => $hdrs,
                        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                        CURLOPT_CONNECTTIMEOUT => 5,
                        CURLOPT_TIMEOUT => $isLocal ? 200 : 35,
                        CURLOPT_NOSIGNAL => true
                    ]);
                    $res = curl_exec($ch);
                    $curlError = curl_error($ch);
                    $curlErrno = curl_errno($ch);
                    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);

                    if ($res === false) throw new RuntimeException("Error cURL {$curlErrno}: " . ($curlError ?: 'Sin conexión'));
                    $data = json_decode((string)$res, true);
                    if ($code < 200 || $code >= 300) {
                        $apiError = is_array($data) ? (string)($data['error']['message'] ?? $data['error'] ?? '') : '';
                        throw new RuntimeException("HTTP {$code}: " . ($apiError !== '' ? $apiError : substr((string)$res, 0, 1000)));
                    }
                    if (!is_array($data)) throw new RuntimeException('Respuesta JSON inválida: ' . substr((string)$res, 0, 500));
                    $ans = trim((string)($data['choices'][0]['message']['content'] ?? ''));
                    if ($ans === '') throw new RuntimeException('Respuesta vacía en choices.message.content.');
                } elseif ($prov === 'claude') {
                    $msgs = [];
                    foreach ($useHist as $msg) $msgs[] = ['role' => ($msg['sender'] === 'user' ? 'user' : 'assistant'), 'content' => $msg['message']];
                    $msgs[] = ['role' => 'user', 'content' => $useUser];
                    $ch = curl_init('https://api.anthropic.com/v1/messages');
                    curl_setopt_array($ch, [
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_POST => true,
                        CURLOPT_HTTPHEADER => ['Content-Type: application/json', "x-api-key: {$key}", 'anthropic-version: 2023-06-01'],
                        CURLOPT_POSTFIELDS => json_encode(['model' => $mId, 'max_tokens' => 4096, 'system' => $useSys, 'messages' => $msgs], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                        CURLOPT_CONNECTTIMEOUT => 5,
                        CURLOPT_TIMEOUT => 35,
                        CURLOPT_NOSIGNAL => true
                    ]);
                    $res = curl_exec($ch);
                    $curlError = curl_error($ch);
                    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    if ($res === false) throw new RuntimeException('Error cURL en Claude: ' . ($curlError ?: 'sin respuesta'));
                    $data = json_decode((string)$res, true);
                    if ($code !== 200) throw new RuntimeException($data['error']['message'] ?? "HTTP {$code}");
                    $ans = (string)($data['content'][0]['text'] ?? '');
                }
                if (trim($ans) !== '') return ['answer' => $ans, 'used_model' => "{$prov}:{$mId}"];
            } catch (Throwable $e) {
                $errors[] = "{$prov}:{$mId} -> " . $e->getMessage();
            }
        }
        throw new RuntimeException(!empty($errors) ? implode(' | ', $errors) : 'No active AI providers available.');
    }
}
