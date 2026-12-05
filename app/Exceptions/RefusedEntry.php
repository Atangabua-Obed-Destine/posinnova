<?php

namespace App\Exceptions;

use Exception;

/**
 * PosInnova (safety checks): an entry the system refuses because it cannot be right (a return of more than
 * was sold, a negative quantity...). Its message is written for the user and is shown as it is; the
 * controllers that catch exceptions show it instead of "Something went wrong".
 */
class RefusedEntry extends Exception
{
}
