<?php

declare(strict_types=1);

$directory = $argv[1];
$stan = json_decode(file_get_contents($directory . '/phpstan.json'), true, 512, JSON_THROW_ON_ERROR);
$cs = json_decode(file_get_contents($directory . '/phpcs.json'), true, 512, JSON_THROW_ON_ERROR);
$stanRules = [];
$stanPriority = [];
foreach ($stan['files'] ?? [] as $file => $details) {
    foreach ($details['messages'] as $message) {
        $rule = $message['identifier'] ?? 'unknown';
        $stanRules[$rule] = ($stanRules[$rule] ?? 0) + 1;
        $stanPriority[] = [
            'file' => basename($file),
            'line' => $message['line'] ?? null,
            'rule' => $rule,
            'message' => $message['message'],
        ];
    }
}
$styleRules = [];
$styleFiles = [];
foreach ($cs['files'] ?? [] as $file => $details) {
    $count = ($details['errors'] ?? 0) + ($details['warnings'] ?? 0);
    if (!$count) {
        continue;
    }
    $styleFiles[$file] = $count;
    foreach ($details['messages'] as $message) {
        $rule = $message['source'];
        $styleRules[$rule] = ($styleRules[$rule] ?? 0) + 1;
    }
}
arsort($stanRules);
arsort($styleRules);
arsort($styleFiles);
$summary = [
    'staticAnalysis' => $stan['totals'] ?? null,
    'globalErrors' => $stan['errors'] ?? [],
    'staticRules' => $stanRules,
    'staticAffectedFiles' => count($stan['files'] ?? []),
    'style' => $cs['totals'] ?? null,
    'styleAffectedFiles' => count($styleFiles),
    'styleRules' => $styleRules,
    'styleWorstFiles' => array_slice($styleFiles, 0, 15, true),
];
file_put_contents($directory . '/summary.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode(['phase09BackendQuality' => $summary], JSON_THROW_ON_ERROR) . PHP_EOL;
foreach (array_slice($stanPriority, 0, 100) as $finding) {
    echo json_encode(['phase09PhpStanFinding' => $finding], JSON_THROW_ON_ERROR) . PHP_EOL;
}
