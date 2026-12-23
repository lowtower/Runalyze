<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle;

use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Bundles are auto configured as Twig paths, public resources etc.
 * So having this will bootstrap a lot of boilerplate for console commands
 * and so on.
 */
class CoreBundle extends Bundle {}
