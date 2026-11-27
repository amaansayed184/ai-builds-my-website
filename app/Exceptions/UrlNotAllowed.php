<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The link points somewhere the server must not fetch. The message is safe to
 * show the owner.
 */
class UrlNotAllowed extends RuntimeException {}
