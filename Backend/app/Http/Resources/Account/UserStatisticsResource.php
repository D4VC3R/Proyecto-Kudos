<?php

namespace App\Http\Resources\Account;

use App\Http\Resources\Items\ItemListResource;
use App\Models\Category;
use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Estadísticas de una persona (UserStatisticsService::forUser()). Son solo para ella: ninguna otra respuesta las lleva.
 */
class UserStatisticsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $records = $this->resource['records'];

        return [
            /** @var int */
            'total_votes' => $this->resource['total_votes'],
            /** @var int */
            'total_skips' => $this->resource['total_skips'],
            /** @var int */
            'total_want' => $this->resource['total_want'],
            /** @var int */
            'total_not_interested' => $this->resource['total_not_interested'],
            /** @var float|null */
            'average_rating' => $this->resource['average_rating'],
            /** @var string|null */
            'favorite_category' => $this->resource['favorite_category'],
            /** @var int */
            'accepted_proposals' => $this->resource['accepted_proposals'],
            /** @var int */
            'total_comments' => $this->resource['total_comments'],
            /** @var int */
            'current_login_streak' => $this->resource['current_login_streak'],
            /** @var int */
            'max_login_streak' => $this->resource['max_login_streak'],
            /** @var int */
            'total_kudos' => $this->resource['total_kudos'],
            /** @var array{titles: int, average: float|null, distribution: array<int, array{min: int, max: int, count: int}>} */
            'ratings' => $this->resource['ratings'],
            /** @var array<int, array{category: array{id: string, name: string, slug: string, icon: string|null}, ratings: array{titles: int, average: float|null, distribution: array<int, array{min: int, max: int, count: int}>}, top_100: array{rated: int, total: int}}> */
            'by_category' => $this->resource['by_category']->map(fn (array $entry) => [
                ...$entry,
                'category' => $entry['category']->only(Category::SUMMARY),
            ])->all(),
            /** @var array<int, array{month: string, rated: int, imported: int}> */
            'monthly_activity' => $this->resource['monthly_activity'],
            /** @var array{movies: array{hours: float, titles: int, without_data: int}, series: array{episodes: int, titles: int, without_data: int}} */
            'time_spent' => $this->resource['time_spent'],
            'records' => [
                'oldest' => $records['oldest'] === null ? null : $this->itemRecord($records['oldest']),
                'longest_movie' => $records['longest_movie'] === null ? null : [
                    ...$this->itemRecord($records['longest_movie']),
                    /** @var int */
                    'minutes' => $records['longest_movie']->minutes,
                ],
                'contrarian' => $records['contrarian'] === null ? null : $this->itemRecord($records['contrarian']),
                /** @var array{month: string, titles: int}|null */
                'busiest_month' => $records['busiest_month'],
            ],
        ];
    }

    /** @return array{item: ItemListResource, rating: int} */
    private function itemRecord(Item $item): array
    {
        return [
            'item' => new ItemListResource($item),
            /** @var int */
            'rating' => $item->user_rating,
        ];
    }
}
