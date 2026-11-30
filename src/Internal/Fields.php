<?php

declare(strict_types=1);

namespace Entropost\Internal;

use DateTimeImmutable;
use Exception;
use UnexpectedValueException;

/**
 * Reads typed fields out of a decoded API answer. A field of the wrong type
 * means the answer is not the documented shape, which is reported, not guessed
 * around.
 *
 * @internal
 */
final class Fields
{
    /**
     * @param array<mixed> $data
     */
    public static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value)) {
            throw self::unexpected($key, 'a string');
        }

        return $value;
    }

    /**
     * A string that may be missing, null or empty; all three read as null.
     *
     * @param array<mixed> $data
     */
    public static function optionalString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            throw self::unexpected($key, 'a string');
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    public static function int(array $data, string $key): int
    {
        $value = $data[$key] ?? null;
        if (!is_int($value)) {
            throw self::unexpected($key, 'an integer');
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    public static function time(array $data, string $key): DateTimeImmutable
    {
        return self::parseTime(self::string($data, $key), $key);
    }

    /**
     * @param array<mixed> $data
     */
    public static function optionalTime(array $data, string $key): ?DateTimeImmutable
    {
        $value = self::optionalString($data, $key);

        return $value === null ? null : self::parseTime($value, $key);
    }

    /**
     * A list of strings; missing or null reads as empty.
     *
     * @param array<mixed> $data
     *
     * @return list<string>
     */
    public static function strings(array $data, string $key): array
    {
        $strings = [];
        foreach (self::listOf($data, $key, 'a list of strings') as $value) {
            if (!is_string($value)) {
                throw self::unexpected($key, 'a list of strings');
            }
            $strings[] = $value;
        }

        return $strings;
    }

    /**
     * A list of JSON objects; missing or null reads as empty.
     *
     * @param array<mixed> $data
     *
     * @return list<array<mixed>>
     */
    public static function list(array $data, string $key): array
    {
        $objects = [];
        foreach (self::listOf($data, $key, 'a list of objects') as $value) {
            if (!is_array($value)) {
                throw self::unexpected($key, 'a list of objects');
            }
            $objects[] = $value;
        }

        return $objects;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    public static function object(array $data, string $key): array
    {
        $value = $data[$key] ?? null;
        if (!is_array($value)) {
            throw self::unexpected($key, 'an object');
        }

        return $value;
    }

    /**
     * Tags as the API writes them: `[{"name": ..., "value": ...}]`.
     *
     * @param array<mixed> $data
     *
     * @return list<array{name: string, value: string}>
     */
    public static function tags(array $data, string $key): array
    {
        $tags = [];
        foreach (self::list($data, $key) as $tag) {
            $tags[] = ['name' => self::string($tag, 'name'), 'value' => self::string($tag, 'value')];
        }

        return $tags;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<mixed>
     */
    private static function listOf(array $data, string $key, string $expected): array
    {
        $value = $data[$key] ?? null;
        if ($value === null) {
            return [];
        }
        if (!is_array($value) || !array_is_list($value)) {
            throw self::unexpected($key, $expected);
        }

        return $value;
    }

    private static function parseTime(string $value, string $key): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($value);
        } catch (Exception $e) {
            throw new UnexpectedValueException(sprintf('entropost: "%s" is not a time: %s', $key, $value), 0, $e);
        }
    }

    private static function unexpected(string $key, string $expected): UnexpectedValueException
    {
        return new UnexpectedValueException(sprintf('entropost: the answer\'s "%s" is not %s', $key, $expected));
    }
}
