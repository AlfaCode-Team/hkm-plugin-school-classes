<?php

declare(strict_types=1);

namespace Plugins\SchoolClasses\API\DTO;

/**
 * One registered class: its catalogue spelling, section and registered teacher.
 *
 * `teacherId` is the class's REGISTERED teacher. It is not an access grant —
 * "may this teacher touch this class" is {@see \Plugins\SchoolClasses\API\Contracts\SchoolCatalogueContract::mayTeachClass()}.
 */
final readonly class ClassRecord
{
    public function __construct(
        public int $id,
        public string $classLevel,
        public ?string $section,
        public ?string $teacherId,
    ) {}
}
