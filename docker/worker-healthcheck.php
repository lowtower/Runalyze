<?php

declare(strict_types=1);

// The marker is written by Messenger after entering its receive loop.
// It is local to the container's temporary filesystem, not a shared volume.
if (!is_file('/tmp/runalyze-worker-ready') || file_get_contents('/tmp/runalyze-worker-ready') !== '1') {
    exit(1);
}

$command = file_get_contents('/proc/1/cmdline');
$status = file_get_contents('/proc/1/status');

if ($command === false || $status === false || !in_array('messenger:consume', explode("\0", $command), true)) {
    exit(1);
}

// SIGTERM is signal 15 (bit 14); inspect PID 1, not this healthcheck process.
if (preg_match('/^SigCgt:\s+([0-9a-f]+)$/mi', $status, $matches) !== 1) {
    exit(1);
}

exit((hexdec(substr($matches[1], -4)) & 0x4000) !== 0 ? 0 : 1);
