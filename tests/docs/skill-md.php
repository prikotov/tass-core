<?php
/**
 * Офлайн-тесты tass-core: структура SKILL.md. Запуск: php tests/docs/skill-md.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';

$skill = (string)file_get_contents(dirname(__DIR__, 2) . '/SKILL.md');
$lines = explode("\n", $skill);
check(($lines[0] ?? '') === '---', 'SKILL.md: frontmatter открывается');
check(str_starts_with($lines[1] ?? '', 'name: tass-core'), 'SKILL.md: name');
check(str_starts_with($lines[2] ?? '', 'description: '), 'SKILL.md: description');
check(array_search('---', array_slice($lines, 1, 20), true) !== false, 'SKILL.md: frontmatter закрывается');
foreach (['Когда использовать', 'Как использовать', 'Результат', 'Правила для агента'] as $h) {
    check(str_contains($skill, '## ' . $h), "SKILL.md: раздел {$h}");
}
check(substr_count($skill, "\n") <= 500, 'SKILL.md: до 500 строк');
check((bool)preg_match('/^hash: [0-9a-f]{64}$/m', $skill), 'SKILL.md: hash заполнен');
check(!str_contains($skill, '{{'), 'SKILL.md: плейсхолдеры заполнены');
$descLine = '';
foreach ($lines as $line) {
    if (str_starts_with($line, 'description:')) {
        $descLine = trim(substr($line, strlen('description:')));
        break;
    }
}
if (str_contains($descLine, ': ')) {
    check(preg_match('~^".*"$~u', $descLine) === 1, 'SKILL.md: description с «: » в кавычках');
}
testFinish('docs');
