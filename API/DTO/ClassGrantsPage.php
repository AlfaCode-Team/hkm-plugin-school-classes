<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\API\DTO;

/**
 * The grants page: who may teach which class, and the grants that the
 * authorisation check cannot see.
 *
 * READ-ONLY. There is no grant writer in this port, so the page carries no
 * control that could write one, and the server decides every answer from the
 * stored rows rather than from anything the page sends.
 *
 * @phpstan-type Class array{classLevel:string, track:string, registered:bool, teacherIds:list<string>}
 * @phpstan-type Legacy array{teacherId:string, stored:string, canonical:?string}
 */
final readonly class ClassGrantsPage
{
    /**
     * @param  list<Class>  $classes  grants stored in the catalogue spelling, in catalogue order
     * @param  list<Legacy> $legacy   grants stored in any other spelling; mayTeachClass() cannot see them
     * @param  array{classes:int, grants:int, teachers:int, legacyGrants:int} $totals
     */
    public function __construct(
        public array $classes,
        public array $legacy,
        public array $totals,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'classes' => $this->classes,
            'legacy'  => $this->legacy,
            'totals'  => $this->totals,
        ];
    }
}
