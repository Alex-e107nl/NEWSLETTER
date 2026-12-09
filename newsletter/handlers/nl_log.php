<?php
/**
 * Newsletter plugin - Delivery and read tracking log writer/reader
 */

if (!defined('e107_INIT')) { exit; }

class nl_log
{
    const LOG_FILE = 'delivery.log';
    const MAX_LOG_SIZE = 5242880; // 5MB
    
    /**
     * Get full path to log file
     * 
     * @return string Absolute path
     */
    public static function getLogPath()
    {
        return __DIR__ . '/../logs/' . self::LOG_FILE;
    }

    /**
     * Ensure logs directory exists and is writable
     * 
     * @return bool TRUE on success
     */
    private static function ensureLogDir()
    {
        $dir = dirname(self::getLogPath());
        
        if (!is_dir($dir)) {
            return mkdir($dir, 0755, true);
        }
        
        return is_writable($dir);
    }

    /**
     * Rotate log if too large (keep last N entries)
     * 
     * @param int $maxLines Maximum lines to keep after rotation
     */
    private static function rotateIfNeeded($maxLines = 10000)
    {
        $path = self::getLogPath();
        
        if (!file_exists($path)) {
            return;
        }
        
        $size = filesize($path);
        if ($size < self::MAX_LOG_SIZE) {
            return;
        }
        
        // Read all lines, keep last N
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $keep = array_slice($lines, -$maxLines);
        
        file_put_contents($path, implode("\n", $keep) . "\n", LOCK_EX);
    }

    /**
     * Write a log entry (JSON format for easy parsing)
     * 
     * @param string $event Event type: 'sent', 'delivered', 'bounced', 'failed', 'read'
     * @param array $data Additional data to log
     * @return bool TRUE on success
     */
    public static function write($event, $data = [])
    {
        if (!self::ensureLogDir()) {
            error_log('Newsletter: Cannot create logs directory');
            return false;
        }
        
        self::rotateIfNeeded();
        
        $entry = array_merge([
            'timestamp' => time(),
            'datetime'  => date('Y-m-d H:i:s'),
            'event'     => $event,
        ], $data);
        
        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . "\n";
        
        return file_put_contents(self::getLogPath(), $line, FILE_APPEND | LOCK_EX) !== false;
    }

    /**
     * Read log entries with optional filtering
     * 
     * @param array $filters Filter criteria: ['event' => 'sent', 'from' => timestamp, etc.]
     * @param int $limit Maximum entries to return (0 = all)
     * @return array Array of log entries
     */
    public static function read($filters = [], $limit = 0)
    {
        $path = self::getLogPath();
        
        if (!file_exists($path)) {
            return [];
        }
        
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $entries = [];
        
        foreach ($lines as $line) {
            $entry = json_decode($line, true);
            
            if (!$entry || !isset($entry['event'])) {
                continue;
            }
            
            // Apply filters
            $match = true;
            
            if (isset($filters['event']) && $entry['event'] !== $filters['event']) {
                $match = false;
            }
            
            if (isset($filters['from']) && $entry['timestamp'] < $filters['from']) {
                $match = false;
            }
            
            if (isset($filters['to']) && $entry['timestamp'] > $filters['to']) {
                $match = false;
            }
            
            if ($match) {
                $entries[] = $entry;
            }
        }
        
        // Sort by timestamp descending (newest first)
        usort($entries, function($a, $b) {
            return $b['timestamp'] - $a['timestamp'];
        });
        
        if ($limit > 0) {
            $entries = array_slice($entries, 0, $limit);
        }
        
        return $entries;
    }

    /**
     * Get summary statistics from log
     * 
     * @param int $since Timestamp (default: last 30 days)
     * @return array Stats keyed by event type
     */
    public static function getStats($since = null)
    {
        if ($since === null) {
            $since = time() - (30 * 86400); // Last 30 days
        }
        
        $entries = self::read(['from' => $since]);
        
        $stats = [
            'sent'      => 0,
            'failed'    => 0,
            'read'      => 0,
        ];
        
        foreach ($entries as $entry) {
            if (isset($stats[$entry['event']])) {
                $stats[$entry['event']]++;
            }
        }
        
        return $stats;
    }

    /**
     * Clear all log entries (use with caution!)
     * 
     * @return bool TRUE on success
     */
    public static function clear()
    {
        $path = self::getLogPath();
        
        if (file_exists($path)) {
            return unlink($path);
        }
        
        return true;
    }

    /**
     * Export log as CSV download
     * 
     * @param array $filters Same as read() filters
     */
    public static function exportCsv($filters = [])
    {
        $entries = self::read($filters);
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="newsletter_log_' . date('Ymd_His') . '.csv"');
        
        $out = fopen('php://output', 'w');
        
        // Header row
        fputcsv($out, ['Timestamp', 'Datetime', 'Event', 'Email', 'User ID', 'Newsletter ID', 'Details']);
        
        foreach ($entries as $entry) {
            fputcsv($out, [
                $entry['timestamp'],
                $entry['datetime'],
                $entry['event'],
                $entry['email'] ?? '',
                $entry['user_id'] ?? '',
                $entry['newsletter_id'] ?? '',
                json_encode(array_diff_key($entry, array_flip(['timestamp', 'datetime', 'event']))),
            ]);
        }
        
        fclose($out);
        exit;
    }
}