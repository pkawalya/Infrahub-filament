<?php

namespace App\Services\Inventory;

/** An inventory step that cannot go ahead. The message is written for the person on screen. */
class InventoryProblem extends \RuntimeException {}
