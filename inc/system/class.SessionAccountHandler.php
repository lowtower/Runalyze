<?php

declare(strict_types=1);

/**
 * This file contains class::SessionAccountHandler
 * @package Runalyze\System
 */
/**
 * Class: SessionAccountHandler
 *
 * @author Michael Pohl
 * @author Hannes Christiansen
 * @package Runalyze\System
 * @deprecated since v3.0
 */
class SessionAccountHandler
{
    /**
     * Array containing userrow from database
     */
    private static array $Account = [];

    /**
     * @var (Closure(): ?int)|null
     */
    private static ?Closure $accountIdResolver = null;

    /**
     * Is anyone logged in?
     */
    public static function isLoggedIn(): bool
    {
        return isset($_SESSION['accountid']);
    }

    /**
     * Set internal account-data
     */
    public static function setAccount(array $Account = []): void
    {
        self::$Account = $Account;
    }

    /**
     * @template T
     * @param Closure(): ?int $resolveAccountId
     * @param Closure(): T $callback
     * @return T
     */
    public static function withAccountIdResolver(Closure $resolveAccountId, Closure $callback): mixed
    {
        $previousResolver = self::$accountIdResolver;
        self::$accountIdResolver = $resolveAccountId;

        try {
            return $callback();
        } finally {
            self::$accountIdResolver = $previousResolver;
        }
    }

    /**
     * Get ID of current user
     */
    public static function getId(): int
    {
        $accountId = self::$accountIdResolver instanceof \Closure ? (self::$accountIdResolver)() : null;

        return $accountId ?? self::$Account['id'] ?? -1;
    }

    /**
     * Get name of current user
     */
    public static function getName(): string
    {
        if (! isset(self::$Account['name'])) {
            return '';
        }

        return self::$Account['name'];
    }

    /**
     * Get users gender
     */
    public static function getGender(): mixed
    {
        if (! isset(self::$Account['gender'])) {
            return null;
        }

        return self::$Account['gender'];
    }

    /**
     * Get users year of birth
     */
    public static function getBirthYear(): ?int
    {
        if (! isset(self::$Account['birthyear'])) {
            return null;
        }

        return self::$Account['birthyear'];
    }

    /**
     * Get language of current user
     */
    public static function getLanguage(): string
    {
        if (! isset(self::$Account['language'])) {
            return '';
        }

        return self::$Account['language'];
    }

    /**
     * Get timezone of current user
     */
    public static function getTimezone(): string
    {
        if (! isset(self::$Account['timezone'])) {
            return '';
        }

        return (string) self::$Account['timezone'];
    }
}
