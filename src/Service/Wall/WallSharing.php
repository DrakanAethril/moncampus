<?php

declare(strict_types=1);

namespace App\Service\Wall;

use App\Service\PostValue;
use Symfony\Component\HttpFoundation\Request;

/**
 * What the sharing form holds, as it was posted: whole classes, Options by class
 * (`options[class][] = option`), groups by lot (`groups[lot][] = rank`, « Groupe 1 » being 1), and
 * people - and `public`, ticked when anybody may open the wall by its link. Ids and nothing else: App\Service\Wall\WallAudience says which of them this owner may add.
 */
final readonly class WallSharing
{
    /**
     * @param list<int>             $programIds
     * @param array<int, list<int>> $optionIdsByProgram
     * @param array<int, list<int>> $groupRanksByBatch
     * @param list<int>             $memberIds
     */
    public function __construct(
        public array $programIds = [],
        public array $optionIdsByProgram = [],
        public array $groupRanksByBatch = [],
        public array $memberIds = [],
        public bool $public = false,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            PostValue::intList($request, 'programs'),
            PostValue::intListMap($request, 'options'),
            PostValue::intListMap($request, 'groups'),
            PostValue::intList($request, 'members'),
            $request->request->getBoolean('public'),
        );
    }

    public function namesOption(int $programId, int $optionId): bool
    {
        return \in_array($optionId, $this->optionIdsByProgram[$programId] ?? [], true);
    }

    public function namesGroup(int $batchId, int $rank): bool
    {
        return \in_array($rank, $this->groupRanksByBatch[$batchId] ?? [], true);
    }
}
