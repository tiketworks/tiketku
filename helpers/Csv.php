<?php
/**
 * Small CSV writer (US-13). Cells that start with = + - @ are prefixed with an apostrophe so
 * Excel never runs a name like "=HYPERLINK(...)" as a formula (CSV injection).
 */
class Csv {
    public static function cell($value): string {
        $text = (string) $value;
        if ($text !== '' && strpos("=+-@\t\r", $text[0]) !== false) {
            $text = "'" . $text;
        }
        return '"' . str_replace('"', '""', $text) . '"';
    }

    public static function line(array $cells): string {
        return implode(',', array_map([self::class, 'cell'], $cells)) . "\r\n";
    }

    /** Whole file as text, with a UTF-8 BOM so Excel shows names with accents correctly. */
    public static function build(array $header, array $rows): string {
        $out = "\xEF\xBB\xBF" . self::line($header);
        foreach ($rows as $row) {
            $out .= self::line($row);
        }
        return $out;
    }
}
