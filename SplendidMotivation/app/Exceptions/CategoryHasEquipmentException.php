<?php

namespace App\Exceptions;

use RuntimeException;

/** A categoria tem equipamentos associados e não pode ser eliminada (API: 409). */
class CategoryHasEquipmentException extends RuntimeException {}
