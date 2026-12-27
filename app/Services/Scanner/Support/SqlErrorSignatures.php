<?php

namespace App\Services\Scanner\Support;

final class SqlErrorSignatures
{
    private const string PATTERN = '~You have an error in your SQL syntax|SQLSTATE\[\w+\]|mysqli?_(?:fetch|query|num_rows)\w*\(\)|MariaDB server version for the right syntax|unclosed quotation mark after the character string|Incorrect syntax near|Microsoft OLE DB Provider|ODBC SQL Server Driver|quoted string not properly terminated|\bORA-\d{5}\b|PostgreSQL.{1,40}ERROR|pg_(?:query|exec)\(\)|unterminated quoted string at or near|syntax error at or near|SQLite3?(?:::|Exception|\.Exception| error)|sqlite3\.OperationalError|unrecognized token: |near ".{1,40}": syntax error|SequelizeDatabaseError~i';

    /**
     * Return the first database error message in the text, if any.
     */
    public static function find(string $text): ?string
    {
        return preg_match(self::PATTERN, html_entity_decode($text, ENT_QUOTES), $match) === 1 ? $match[0] : null;
    }
}
