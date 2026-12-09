<?php
/**
 * Newsletter plugin - CSV import helper for audience management
 */

if (!defined('e107_INIT')) { exit; }

class nl_csv
{
    const MAX_FILE_SIZE = 2097152; // 2MB
    const ALLOWED_MIME = ['text/csv', 'text/plain', 'application/vnd.ms-excel'];

    /**
     * Validate uploaded CSV file
     * 
     * @param array $file $_FILES entry
     * @return string|false Error message or FALSE if valid
     */
    public static function validateUpload($file)
    {
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return 'Invalid upload';
        }

        if ($file['size'] > self::MAX_FILE_SIZE) {
            return 'File too large (max 2MB)';
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mime, self::ALLOWED_MIME)) {
            return 'Invalid file type (must be CSV)';
        }

        return false; // Valid
    }

    /**
     * Parse CSV and extract email/name pairs
     * 
     * @param string $filePath Path to CSV file
     * @param array $columnMap Mapping: ['email' => col_index, 'name' => col_index]
     * @return array ['rows' => [...], 'errors' => [...]]
     */
    public static function parse($filePath, $columnMap = [])
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            return ['rows' => [], 'errors' => ['Cannot read file']];
        }

        $handle = fopen($filePath, 'r');
        if (!$handle) {
            return ['rows' => [], 'errors' => ['Cannot open file']];
        }

        // Read header to auto-detect columns if not mapped
        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);
            return ['rows' => [], 'errors' => ['Empty or invalid CSV']];
        }

        // Auto-detect email column
        $emailCol = $columnMap['email'] ?? null;
        if ($emailCol === null) {
            foreach ($header as $idx => $colName) {
                $lower = strtolower(trim($colName));
                if (strpos($lower, 'mail') !== false || strpos($lower, 'e-mail') !== false) {
                    $emailCol = $idx;
                    break;
                }
            }
        }

        // Auto-detect name column
        $nameCol = $columnMap['name'] ?? null;
        if ($nameCol === null && $emailCol !== null) {
            foreach ($header as $idx => $colName) {
                $lower = strtolower(trim($colName));
                if ((strpos($lower, 'name') !== false || strpos($lower, 'naam') !== false) && $idx !== $emailCol) {
                    $nameCol = $idx;
                    break;
                }
            }
        }

        if ($emailCol === null) {
            fclose($handle);
            return ['rows' => [], 'errors' => ['Could not detect email column. Please map columns manually.']];
        }

        // Reset and parse data rows
        rewind($handle);
        fgetcsv($handle); // Skip header again

        $rows = [];
        $errors = [];
        $lineNum = 1;

        while (($data = fgetcsv($handle)) !== false) {
            $lineNum++;

            if (!isset($data[$emailCol])) {
                $errors[] = "Line {$lineNum}: Missing email column";
                continue;
            }

            $email = trim($data[$emailCol]);
            
            // Basic validation
            if (empty($email)) {
                $errors[] = "Line {$lineNum}: Empty email address";
                continue;
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Line {$lineNum}: Invalid email: {$email}";
                continue;
            }

            $name = '';
            if ($nameCol !== null && isset($data[$nameCol])) {
                $name = trim($data[$nameCol]);
            }

            // Name is required - skip row with error if missing
            if (empty($name)) {
                $errors[] = "Line {$lineNum}: Missing name for {$email}";
                continue;
            }

            $rows[] = [
                'email' => strtolower($email),
                'name'  => $name,
                'line'  => $lineNum,
            ];
        }

        fclose($handle);

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * Preview first N rows from CSV without full parse
     * 
     * @param string $filePath Path to CSV file
     * @param int $limit Number of rows to preview
     * @return array Preview data
     */
    public static function preview($filePath, $limit = 5)
    {
        if (!file_exists($filePath)) {
            return [];
        }

        $handle = fopen($filePath, 'r');
        if (!$handle) {
            return [];
        }

        $header = fgetcsv($handle);
        $rows = [];
        $count = 0;

        while (($data = fgetcsv($handle)) !== false && $count < $limit) {
            $rows[] = array_combine($header, $data);
            $count++;
        }

        fclose($handle);

        return ['header' => $header, 'rows' => $rows];
    }

    /**
     * Generate sample CSV template for download
     */
    public static function generateTemplate()
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="newsletter_import_template.csv"');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['Email Address', 'Full Name']);
        fputcsv($out, ['john.doe@example.com', 'John Doe']);
        fputcsv($out, ['jane.smith@example.com', 'Jane Smith']);
        fclose($out);
        exit;
    }
}