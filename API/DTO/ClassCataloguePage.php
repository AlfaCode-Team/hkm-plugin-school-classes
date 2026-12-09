<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\API\DTO;

/**
 * The class register page: what the page renders, and exactly what it is sent.
 *
 * `toArray()` is the page's props, serialised into the page object. Only the
 * keys below leave the server, so a field added to a row here is a field a
 * browser can read.
 *
 * @phpstan-type RegisterRow array{id:int, classLevel:string, storedAs:?string, section:?string, teacherIds:list<string>}
 * @phpstan-type Subject array{subjectId:int, title:string, subtitle:?string, subSubjects:list<array{id:int, name:string, teacherIds:list<string>}>}
 */
final readonly class ClassCataloguePage
{
    /**
     * @param  int  $catalogueTotal    classes in the catalogue (147 today)
     * @param  int  $registeredLevels  distinct catalogue classes with at least one section registered
     * @param  list<array{label:string, rows:list<RegisterRow>}> $groups
     * @param  list<array{table:string, value:string, canonical:?string}> $nonCanonical
     * @param  null|array{requested:string, classLevel:?string, subjects:list<Subject>} $selected
     */
    public function __construct(
        public int $catalogueTotal,
        public int $registeredLevels,
        public array $groups,
        public array $nonCanonical,
        public ?array $selected,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'catalogue' => [
                'total'      => $this->catalogueTotal,
                'registered' => $this->registeredLevels,
            ],
            'groups'       => $this->groups,
            'nonCanonical' => $this->nonCanonical,
            'selected'     => $this->selected,
        ];
    }
}
