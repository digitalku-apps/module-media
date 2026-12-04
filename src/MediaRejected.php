<?php

declare(strict_types=1);

namespace Digitalku\Modules\Media;

use RuntimeException;

/** An upload or edit was refused; the message is shown to the user. */
class MediaRejected extends RuntimeException {}
