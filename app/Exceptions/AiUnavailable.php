<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The AI could not answer, and the message is safe to show the owner.
 */
class AiUnavailable extends RuntimeException {}
