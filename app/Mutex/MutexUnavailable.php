<?php

declare(strict_types=1);

namespace App\Mutex;

use RuntimeException;

final class MutexUnavailable extends RuntimeException {}
