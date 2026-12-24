<?php

namespace App\Libraries;

use Config\Database;
use Throwable;

/**
 * Records application, data-change, database, and error events per day
 * into the activity_logs table with exact timestamps.
 */
class ActivityLogger
{
    public static function log(
        string $category,
        string $action,
        string $description,
        string $level = 'INFO',
        ?string $actorUsername = null,
        ?string $actorRole = null
    ): void {
        try {
            $now      = date('Y-m-d H:i:s');
            $logDate  = substr($now, 0, 10);
            $session  = function_exists('session') ? session() : null;
            $username = $actorUsername ?? (string) ($session?->get('user_username') ?? 'system');
            $role     = $actorRole ?? (string) ($session?->get('user_role') ?? 'System');
            $ip       = '';
            if (isset($_SERVER['REMOTE_ADDR'])) {
                $ip = (string) $_SERVER['REMOTE_ADDR'];
            }

            $db = Database::connect();
            if (! $db->tableExists('activity_logs')) {
                return;
            }

            $db->table('activity_logs')->insert([
                'log_date'       => $logDate,
                'level'          => strtoupper(trim($level)) ?: 'INFO',
                'category'       => strtoupper(trim($category)) ?: 'SYSTEM',
                'action'         => trim($action),
                'actor_username' => $username !== '' ? $username : 'system',
                'actor_role'     => $role !== '' ? $role : 'System',
                'description'    => $description,
                'ip_address'     => $ip,
                'created_at'     => $now,
            ]);
        } catch (Throwable) {
            // Never disrupt the user's request if logging fails
        }
    }
}
