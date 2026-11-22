<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;

class Pagination
{
    public static function paginate(Builder $query, Request $request): LengthAwarePaginator
    {
        $parameters = Validator::make($request->query(), [
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000000'],
            'per_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:50'],
        ])->validate();

        return $query->paginate(
            (int) ($parameters['per_page'] ?? 10),
            ['*'],
            'page',
            (int) ($parameters['page'] ?? 1)
        )->withQueryString();
    }

    public static function metadata(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
            'previous_page_url' => $paginator->previousPageUrl(),
            'next_page_url' => $paginator->nextPageUrl(),
        ];
    }
}
