<?php

namespace App\Services\CompanyBackup;

/** A restore was refused or failed; the message is safe to show to the company admin. */
class RestoreException extends \RuntimeException {}
