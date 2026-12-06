<?php
/**
 * Общий клиент tass-core: рендер страниц ТАСС в headless Chrome (сайт под
 * JS-челленджем — curl получает заглушку 1,8 КБ), разбор поиска и статьи, CLI.
 * PHP 8.4+, ext-mbstring; нужен google-chrome или chromium. Без composer.
 *
 * Имена классов на сайте хэшированные (…_text__LnYk4) — парсеры матчат по префиксу.
 */
declare(strict_types=1);

final class TassClient
{
    public const HOST = 'https://tass.ru';
    public const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36';
    /** Виртуальное время для JS: сайт должен дорисовать карточки. */
    public const PAGE_TIMEOUT_MS = 10000;

    public static function baseUrl(): string
    {
        $v = getenv('TASS_CORE_BASE_URL');
        return rtrim(is_string($v) && $v !== '' ? $v : self::HOST, '/');
    }

    public static function chrome(): ?string
    {
        $v = getenv('TASS_CORE_CHROME');
        if (is_string($v) && $v !== '') {
            return $v;
        }
        foreach (['google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser'] as $bin) {
            $path = trim((string)shell_exec('command -v ' . escapeshellarg($bin) . ' 2>/dev/null'));
            if ($path !== '' && is_executable($path)) {
                return $path;
            }
        }
        return null;
    }

    public static function nowUtc(): string
    {
        return gmdate('Y-m-d H:i:s') . ' UTC';
    }

    /** DOM страницы через headless Chrome; null — Chrome нет или страница пустая. */
    public static function render(string $url): string
    {
        $chrome = self::chrome();
        if ($chrome === null) {
            self::fail('не найден google-chrome/chromium — задай TASS_CORE_CHROME или установи браузер', ['hint' => 'сайт ТАСС отдаёт данные только после JS; curl получает заглушку']);
        }
        $profile = sys_get_temp_dir() . '/chrome-tass-' . getmypid() . '-' . substr(md5($url), 0, 8);
        $cmd = implode(' ', [
            // Жёсткий потолок: Chrome с бесконечной лентой может не выйти сам (проверено 2026-12-06).
            'timeout', '--kill-after=5', '30',
            escapeshellarg($chrome),
            '--headless=new', '--disable-gpu', '--no-sandbox', '--disable-dev-shm-usage',
            '--disable-blink-features=AutomationControlled',
            '--user-data-dir=' . escapeshellarg($profile),
            '--user-agent=' . escapeshellarg(self::UA),
            // Без --virtual-time-budget: на бесконечной ленте поиска виртуальное время не наступает,
            // Chrome висит > 40 с и игнорирует --timeout. С одним --timeout результаты за ~3 с.
            '--dump-dom', '--timeout=' . self::PAGE_TIMEOUT_MS,
            escapeshellarg($url),
        ]);
        $out = [];
        $rc = 0;
    exec($cmd . ' 2>/dev/null', $out, $rc);
        $html = implode("\n", $out);
        if (is_dir($profile)) {
            self::rrmdir($profile);
        }
        if ($html === '') {
            self::fail("Chrome не вернул DOM для {$url}", ['url' => $url, 'rc' => $rc]);
        }
        return $html;
    }

    private static function rrmdir(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            $p = $dir . '/' . $f;
            if (is_dir($p)) {
                self::rrmdir($p);
            } else {
                @unlink($p);
            }
        }
        @rmdir($dir);
    }

    // ------------------------------------------------------------------
    // Разбор (чистые функции)
    // ------------------------------------------------------------------

    public static function text(string $s): string
    {
        $s = html_entity_decode(preg_replace('~<[^>]+>~u', '', $s) ?? $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('~\s+~u', ' ', $s) ?? $s);
    }

    /** '30 октября' / '30 октября 2025' → 'YYYY-MM-DD' (без года — текущий). */
    public static function ruDate(string $s): ?string
    {
        $m = ['января' => 1, 'февраля' => 2, 'марта' => 3, 'апреля' => 4, 'мая' => 5, 'июня' => 6, 'июля' => 7, 'августа' => 8, 'сентября' => 9, 'октября' => 10, 'ноября' => 11, 'декабря' => 12];
        if (preg_match('~^(\d{1,2})\s+([а-я]+)(?:\s+(\d{4}))?~u', trim($s), $mm) !== 1 || !isset($m[$mm[2]])) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', (int)($mm[3] ?? date('Y')), $m[$mm[2]], (int)$mm[1]);
    }

    /** 'YYYY-MM-DD' → ISO Z (параметр from_date/to_date поиска). */
    public static function isoZ(string $date, bool $end = false): string
    {
        return $date . ($end ? 'T23:59:59.000Z' : 'T00:00:00.000Z');
    }

    /**
     * DOM страницы поиска → ['total' => N|null, 'items' => [[title, url, date, date_text]]].
     * Карточки: <a class="…MaterialCardLayout_link__…" href="/{раздел}/{ID}"> … <div class="…_text__…">Заголовок</div>
     * <div class="…_date__…"><span class="Date_text__…">30 октября</span>.
     */
    public static function parseSearch(string $html): array
    {
        $total = null;
        if (preg_match('~FeedCounter_count__\w+"[^>]*>\s*(\d+)\s*<~', $html, $m) === 1) {
            $total = (int)$m[1];
        }
        $items = [];
        $seen = [];
        $parts = preg_split('~<a\s+class="(?:NonM|M)ediaMaterialCardLayout_link__\w+"~', $html) ?: [];
        foreach (array_slice($parts, 1) as $chunk) {
            if (preg_match('~href="(/[a-z-]+/\d+)"~', $chunk, $u) !== 1 || isset($seen[$u[1]])) {
                continue;
            }
            $seen[$u[1]] = true;
            $title = preg_match('~(?:NonM|M)ediaMaterialCardLayout_text__\w+"[^>]*>(.*?)</div>~s', $chunk, $t) === 1 ? self::text($t[1]) : null;
            if ($title === null || $title === '') {
                continue;
            }
            $dateText = preg_match('~Date_text__\w+[^"]*"[^>]*>([^<]+)<~', $chunk, $d) === 1 ? trim($d[1]) : null;
            $items[] = ['title' => $title, 'url' => self::baseUrl() . $u[1], 'date' => $dateText !== null ? self::ruDate($dateText) : null, 'date_text' => $dateText];
        }
        return ['total' => $total, 'items' => $items];
    }

    /** Статья: h1, JSON-LD datePublished, og:description — лид, абзацы Paragraph_paragraph__. */
    public static function parseArticle(string $html, string $url): array
    {
        $title = preg_match('~<h1[^>]*>(.*?)</h1>~s', $html, $m) === 1 ? self::text($m[1]) : null;
        // JSON-LD: в 03.12 был сырой (<script type="application/ld+json">), с 06.12 приходит
        // экранированным внутри JS-строки (\"datePublished\":\"…\") — допускаем оба вида.
        $dt = preg_match('~\\\\?"datePublished\\\\?"\s*:\s*\\\\?"([^"\\\\]+)~', $html, $m) === 1 ? $m[1] : null;
        $lead = preg_match('~<meta property="og:description" content="([^"]*)"~', $html, $m) === 1 ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : null;
        // Абзацы: тег был <div> (03.12), стал <p> со <span> внутри (06.12) — берём оба.
        // В футере юридические абзацы с тем же классом — тело статьи обрезаем до футера.
        $body = preg_split('~<[^>]*class="[^"]*FooterLayout_~', $html, 2)[0];
        $paras = [];
        if (preg_match_all('~<(p|div) class="Paragraph_paragraph__\w+"[^>]*>(.*?)</\1>~s', $body, $mm) !== false) {
            foreach ($mm[2] as $p) {
                $t = self::text($p);
                if ($t !== '' && !str_starts_with($t, '©')) {
                    $paras[] = $t;
                }
            }
        }
        return ['title' => $title, 'datetime' => $dt, 'date' => $dt !== null ? substr($dt, 0, 10) : null, 'lead' => $lead, 'paragraphs' => $paras, 'text' => implode("\n\n", $paras)];
    }

    public static function searchUrl(string $query, ?string $from, ?string $till): string
    {
        $u = self::baseUrl() . '/search?search=' . rawurlencode($query);
        if ($from !== null) {
            $u .= '&from_date=' . self::isoZ($from);
        }
        if ($till !== null) {
            $u .= '&to_date=' . self::isoZ($till, true);
        }
        return $u;
    }

    // ------------------------------------------------------------------
    // CLI
    // ------------------------------------------------------------------

    public static function argv(array $argv): array
    {
        $opt = [];
        $pos = [];
        $n = count($argv);
        for ($i = 1; $i < $n; $i++) {
            $a = $argv[$i];
            if (str_starts_with($a, '--')) {
                $k = substr($a, 2);
                if (str_contains($k, '=')) {
                    [$k, $v] = explode('=', $k, 2);
                    $opt[$k] = $v;
                    continue;
                }
                $next = $argv[$i + 1] ?? '';
                $opt[$k] = str_starts_with((string)$next, '--') ? '' : $next;
                if ($opt[$k] !== '') {
                    $i++;
                }
            } else {
                $pos[] = $a;
            }
        }
        return [$pos, $opt];
    }

    public static function optString(array $opt, string $key): ?string
    {
        $v = $opt[$key] ?? null;
        return is_string($v) && $v !== '' ? $v : null;
    }

    public static function optInt(array $opt, string $key, int $min, ?int $default = null, ?int $max = null): ?int
    {
        $v = self::optString($opt, $key);
        if ($v === null) {
            return $default;
        }
        $range = $max === null ? "целое ≥ {$min}" : "целое {$min}…{$max}";
        if (preg_match('~^-?\d+$~', $v) !== 1 || (int)$v < $min || ($max !== null && (int)$v > $max)) {
            self::fail("--{$key}: ожидалось {$range}, получено «{$v}»");
        }
        return (int)$v;
    }

    public static function optDate(array $opt, string $key): ?string
    {
        $v = self::optString($opt, $key);
        if ($v === null) {
            return null;
        }
        $d = DateTime::createFromFormat('!Y-m-d', $v);
        if ($d === false || $d->format('Y-m-d') !== $v) {
            self::fail("--{$key}: ожидалась дата YYYY-MM-DD, получено «{$v}»");
        }
        return $v;
    }

    public static function emit(array $json, int $exit = 0): never
    {
        echo json_encode($json, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
        exit($exit);
    }

    public static function fail(string $error, array $extra = [], int $exit = 1): never
    {
        fwrite(STDERR, 'error: ' . $error . "\n");
        self::emit(['ok' => false, 'error' => $error] + $extra, $exit);
    }

    public static function envelope(string $url, string $operation): array
    {
        return ['ok' => true, 'source' => 'tass', 'operation' => $operation, 'url' => $url, 'fetched_at' => self::nowUtc(), 'render' => 'headless-chrome'];
    }
}
