<?php

declare(strict_types=1);

namespace Runalyze\Util;

class ServerParams
{
    /**
     * @return ?int [bytes]
     */
    public function getPostMaxSizeInBytes(): ?int
    {
        return $this->transformStringToBytes($this->getNormalizedIniPostMaxSize());
    }

    /**
     * @return ?int [bytes]
     */
    public function getUploadMaxFilesize(): ?int
    {
        return $this->transformStringToBytes($this->getNormalizedIniUploadMaxFilesize());
    }

    public function getNormalizedIniPostMaxSize(): string
    {
        return strtoupper(trim((string) ini_get('post_max_size')));
    }

    public function getNormalizedIniUploadMaxFilesize(): string
    {
        return strtoupper(trim((string) ini_get('upload_max_filesize')));
    }

    /**
     * @return ?int [bytes]
     */
    public function transformStringToBytes(string $iniSetting): ?int
    {
        $iniMax = strtolower($iniSetting);

        if ($iniMax === '') {
            return null;
        }

        if ($iniMax === '-1') {
            return PHP_INT_MAX;
        }

        $max = ltrim($iniMax, '+');

        if (str_starts_with($max, '0x')) {
            $max = intval($max, 16);
        } elseif (str_starts_with($max, '0')) {
            $max = intval($max, 8);
        } else {
            $max = (int) $max;
        }

        switch (substr($iniMax, -1)) {
            case 't': $max *= 1024;
                // no break
            case 'g': $max *= 1024;
                // no break
            case 'm': $max *= 1024;
                // no break
            case 'k': $max *= 1024;
        }

        return $max;
    }
}
