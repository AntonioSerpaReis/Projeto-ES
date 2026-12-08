<?php

namespace App\Exceptions\Equipamentos;

use RuntimeException;

/** A categoria tem equipamentos associados e não pode ser eliminada (API: 409). */
class CategoryHasEquipmentException extends RuntimeException {}
