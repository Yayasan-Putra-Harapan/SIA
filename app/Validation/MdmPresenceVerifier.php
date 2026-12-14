<?php

namespace App\Validation;

use App\Services\MasterData\MdmRepository;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Validation\DatabasePresenceVerifier;

class MdmPresenceVerifier extends DatabasePresenceVerifier
{
    public function __construct(
        ConnectionResolverInterface $db,
        private readonly MdmRepository $mdmRepository,
    ) {
        parent::__construct($db);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function getCount($collection, $column, $value, $excludeId = null, $idColumn = null, array $extra = []): int
    {
        if (! $this->mdmRepository->isLiveMode() || ! $this->isMdmTable((string) $collection)) {
            return parent::getCount($collection, $column, $value, $excludeId, $idColumn, $extra);
        }

        return $this->mdmRepository->countInMdmTable(
            (string) $collection,
            (string) $column,
            $value,
            $excludeId,
            $idColumn !== null ? (string) $idColumn : null,
            $extra
        );
    }

    /**
     * @param  array<int|string, mixed>  $values
     * @param  array<string, mixed>  $extra
     */
    public function getMultiCount($collection, $column, array $values, array $extra = []): int
    {
        if (! $this->mdmRepository->isLiveMode() || ! $this->isMdmTable((string) $collection)) {
            return parent::getMultiCount($collection, $column, $values, $extra);
        }

        $count = 0;
        foreach (array_unique($values) as $value) {
            if ($this->mdmRepository->countInMdmTable((string) $collection, (string) $column, $value, null, null, $extra) > 0) {
                $count++;
            }
        }

        return $count;
    }

    private function isMdmTable(string $table): bool
    {
        return in_array($table, [
            'education_units',
            'academic_years',
            'semesters',
            'teachers',
            'subjects',
            'classrooms',
            'teacher_assignments',
            'class_schedules',
            'students',
            'extracurriculars',
            'users',
        ], true);
    }
}
