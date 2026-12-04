<?php

namespace App\Utils;

final class UploadSecurity
{
    // Bounded offline screening; no employee file is sent to an external scanner.
    // This is defense in depth, not a complete antivirus engine.
    public static function inspect(string $bytes): void
    {
        $marker = 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE';
        if (stripos($bytes, $marker) !== false) {
            throw new \InvalidArgumentException('File failed security screening.');
        }
    }
    public static function pdf(string $bytes): void
    {
        self::inspect($bytes);
        // Decode PDF name escapes so obfuscated active-content names are rejected.
        $decoded = preg_replace_callback('/#([0-9a-fA-F]{2})/', static fn($m)=>chr(hexdec($m[1])), $bytes);
        if (
            $decoded === null || preg_match((
            '~/(?:JavaScript|JS|Launch|EmbeddedFile|EmbeddedFiles|OpenAction|AA|RichMedia|XFA|Encrypt|S'
            . 'ubmitForm|ImportData|GoToR)\\b~i'
            ), $decoded)
        ) {
            throw new \InvalidArgumentException('Active or encrypted PDF content is not allowed.');
        }
    }
    public static function wordXml(string $xml): void
    {
        self::inspect($xml);
        if (
            preg_match((
            '/<!DOCTYPE|<!ENTITY|TargetMode\\s*=\\s*["\\x27]External["\\x27]|<[^>]*(?:oleObject|altChun'
            . 'k|attachedTemplate|control)\\b/i'
            ), $xml)
        ) {
            throw new \InvalidArgumentException('External or active Word content is not allowed.');
        }
    }
}
