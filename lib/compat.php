<?php
/**
 * Stand-ins for PHP extensions the host may not have (mbstring, zlib), written with
 * PCRE and plain string functions only. Each one is defined only when PHP lacks it,
 * so a host that has the real extension keeps using it.
 *
 * Covers what the Excel export (SimpleXLSXGen) calls: mb_strlen, mb_substr,
 * mb_strtoupper and gzcompress.
 */

if (!function_exists('mb_strlen')) {
    function mb_strlen($s, $encoding = null)
    {
        $s = (string) $s;
        if ($encoding !== null && strtolower($encoding) === '8bit') {
            return strlen($s);
        }
        $n = preg_match_all('/./su', $s);
        return $n === false ? strlen($s) : $n;
    }
}

if (!function_exists('mb_substr')) {
    function mb_substr($s, $start, $length = null, $encoding = null)
    {
        $s = (string) $s;
        if ($encoding !== null && strtolower($encoding) === '8bit') {
            return $length === null ? (string) substr($s, $start) : (string) substr($s, $start, $length);
        }
        $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            $chars = str_split($s);
        }
        $part = $length === null ? array_slice($chars, $start) : array_slice($chars, $start, $length);
        return implode('', $part);
    }
}

if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper($s, $encoding = null)
    {
        // ASCII letters only; enough for sheet names and comparisons.
        return strtoupper((string) $s);
    }
}

if (!function_exists('gzcompress')) {
    /**
     * zlib-format data using "stored" (uncompressed) deflate blocks. Valid for any
     * zip/xlsx reader; files are just not smaller.
     */
    function gzcompress($data, $level = -1, $encoding = 15)
    {
        $data = (string) $data;
        $out = "\x78\x01";
        $len = strlen($data);
        $pos = 0;
        do {
            $chunk = substr($data, $pos, 65535);
            $n = strlen($chunk);
            $pos += $n;
            $final = $pos >= $len ? 1 : 0;
            $out .= chr($final) . pack('v', $n) . pack('v', $n ^ 0xFFFF) . $chunk;
        } while ($pos < $len);
        return $out . hash('adler32', $data, true);
    }
}
