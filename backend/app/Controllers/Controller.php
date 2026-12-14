<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{Request, Validator};

abstract class Controller
{
    protected function validate(Request $r, array $rules): array { return Validator::validate($r->all(), $rules); }
    /** @return array{0:int,1:int,2:int} page, per, offset */
    protected function paging(Request $r, int $defaultPer = 20): array
    {
        $page = max(1, (int) $r->input('page', 1));
        $per = min(100, max(1, (int) $r->input('per_page', $defaultPer)));
        return [$page, $per, ($page - 1) * $per];
    }
}
