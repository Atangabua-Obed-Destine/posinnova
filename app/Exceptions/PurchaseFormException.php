<?php

namespace App\Exceptions;

/**
 * PosInnova: a purchase could not be saved for a reason the user can act on (a line that cannot be, the
 * "looks unusual" warnings not acknowledged...). Its message is written for the user. Any other exception
 * stays "Something went wrong" (details only in the log).
 */
class PurchaseFormException extends \Exception
{
}
