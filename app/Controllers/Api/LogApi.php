<?php

namespace App\Controllers\Api;

use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class LogApi extends BaseApiController
{
    private function isAndre(): bool
    {
        return strtolower(trim((string) (session()->get('user_username') ?? ''))) === 'andre';
    }

    public function index(): ResponseInterface
    {
        if (! $this->isAndre()) {
            return $this->jsonError('Hanya user andre yang dapat melihat Log Sistem.', 403);
        }

        $dateParam  = trim((string) ($this->request->getGet('date') ?? date('Y-m-d')));
        $levelParam = strtoupper(trim((string) ($this->request->getGet('level') ?? 'ALL')));
        $catParam   = strtoupper(trim((string) ($this->request->getGet('category') ?? 'ALL')));

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateParam)) {
            $dateParam = date('Y-m-d');
        }

        // Collect all available dates from both activity_logs and writable/logs/
        $dates = [date('Y-m-d') => true, $dateParam => true];
        $db    = Database::connect();
        if ($db->tableExists('activity_logs')) {
            $dRows = $db->table('activity_logs')
                ->select('log_date')
                ->distinct()
                ->orderBy('log_date', 'DESC')
                ->get()
                ->getResultArray();
            foreach ($dRows as $dr) {
                if (! empty($dr['log_date'])) {
                    $dates[(string) $dr['log_date']] = true;
                }
            }
        }

        $logFiles = glob(WRITEPATH . 'logs/log-*.log') ?: [];
        foreach ($logFiles as $lf) {
            if (preg_match('/log-(\d{4}-\d{2}-\d{2})\.log$/', basename($lf), $m)) {
                $dates[$m[1]] = true;
            }
        }

        $dateList = array_keys($dates);
        rsort($dateList);

        $entries = [];

        // 1. Database activity_logs for the selected date
        if ($db->tableExists('activity_logs')) {
            $rows = $db->table('activity_logs')
                ->where('log_date', $dateParam)
                ->orderBy('id', 'DESC')
                ->limit(1000)
                ->get()
                ->getResultArray();

            foreach ($rows as $r) {
                $entries[] = [
                    'source'   => 'activity',
                    'time'     => (string) ($r['created_at'] ?? ''),
                    'level'    => strtoupper((string) ($r['level'] ?? 'INFO')),
                    'category' => strtoupper((string) ($r['category'] ?? 'SYSTEM')),
                    'action'   => (string) ($r['action'] ?? ''),
                    'actor'    => (string) ($r['actor_username'] ?? 'system') . ' (' . (string) ($r['actor_role'] ?? 'System') . ')',
                    'message'  => (string) ($r['description'] ?? ''),
                    'ip'       => (string) ($r['ip_address'] ?? ''),
                ];
            }
        }

        // 2. CodeIgniter system log file for the selected date
        $filePath = WRITEPATH . 'logs/log-' . $dateParam . '.log';
        if (is_file($filePath)) {
            $lines   = @file($filePath, FILE_IGNORE_NEW_LINES) ?: [];
            $current = null;
            foreach ($lines as $line) {
                if (preg_match('/^([A-Z]+)\s*-\s*(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\s*-->\s*(.*)$/', $line, $m)) {
                    if ($current !== null) {
                        $entries[] = $current;
                    }
                    $current = [
                        'source'   => 'system',
                        'time'     => $m[2],
                        'level'    => strtoupper($m[1]),
                        'category' => 'SYSTEM',
                        'action'   => 'Server Log',
                        'actor'    => 'system',
                        'message'  => trim($m[3]),
                        'ip'       => '',
                    ];
                } elseif ($current !== null && trim($line) !== '') {
                    if (strlen($current['message']) < 1200) {
                        $current['message'] .= "\n" . $line;
                    }
                }
            }
            if ($current !== null) {
                $entries[] = $current;
            }
        }

        // Sort newest first by timestamp
        usort($entries, static fn (array $a, array $b): int => strcmp($b['time'], $a['time']));

        // Daily summary counts (before level/category filters)
        $counts = ['total' => count($entries), 'error' => 0, 'warning' => 0, 'info' => 0];
        foreach ($entries as $e) {
            if (in_array($e['level'], ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], true)) {
                $counts['error']++;
            } elseif ($e['level'] === 'WARNING') {
                $counts['warning']++;
            } else {
                $counts['info']++;
            }
        }

        // Apply level & category filters
        $filtered = array_values(array_filter($entries, static function (array $e) use ($levelParam, $catParam): bool {
            if ($levelParam !== 'ALL' && $levelParam !== '') {
                if ($levelParam === 'ERROR') {
                    if (! in_array($e['level'], ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'], true)) {
                        return false;
                    }
                } elseif ($e['level'] !== $levelParam) {
                    return false;
                }
            }
            if ($catParam !== 'ALL' && $catParam !== '' && $e['category'] !== $catParam) {
                return false;
            }

            return true;
        }));

        return $this->jsonOk([
            'date'   => $dateParam,
            'dates'  => $dateList,
            'counts' => $counts,
            'logs'   => $filtered,
        ]);
    }
}
