<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class RecommendedListingResource extends PublicListingResource
{
    public function __construct($listing, private int $preferenceId, private array $labels, private int $totalWeight)
    {
        parent::__construct($listing);
    }

    public function toArray(Request $request): array
    {
        $explanation = ['matched_criteria' => [], 'unmatched_criteria' => [], 'unknown_criteria' => []];
        foreach ($this->labels as $alias => [$key,$importance]) {
            $group = match ((int) $this->resource->getAttribute($alias)) {
                1 => 'matched_criteria',0 => 'unmatched_criteria',-1 => 'unknown_criteria'
            };
            $explanation[$group][] = ['key' => $key, 'importance' => $importance];
        }

        return [...parent::toArray($request), 'preference_id' => $this->preferenceId,
            'match_score' => $this->totalWeight ? round(100 * $this->matched_weight / $this->totalWeight, 2) : 100, ...$explanation];
    }
}
