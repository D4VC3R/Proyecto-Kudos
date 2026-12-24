<?php

namespace App\Http\Controllers\Items;

use App\Http\Controllers\Controller;
use App\Http\Resources\Items\PersonProfileResource;
use App\Models\Person;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PersonController extends Controller
{
    public function show(Request $request, string $slug): JsonResponse
    {
        $person = Person::query()
            ->withProfile()
            ->where('slug', $slug)
            ->with(['credits.item' => fn ($items) => $items->visible()->with('category')->withUserVote($request->user())])
            ->firstOrFail();

        return $this->respondData(new PersonProfileResource($person));
    }
}
