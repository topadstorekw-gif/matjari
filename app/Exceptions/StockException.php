<?php

namespace App\Exceptions;

use RuntimeException;

/** المخزون لا يكفي لحفظ الطلب أو تعديله */
class StockException extends RuntimeException {}
