<?php

namespace App\Models\Relations;

use App\Models\User;
use App\Services\MasterData\MdmRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @template TRelatedModel of \Illuminate\Database\Eloquent\Model
 * @template TDeclaringModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends BelongsTo<TRelatedModel, TDeclaringModel>
 */
class MdmBelongsTo extends BelongsTo
{
    /**
     * @var list<mixed>
     */
    protected array $mdmEagerKeys = [];

    public function getResults()
    {
        $foreignKeyValue = $this->child->{$this->foreignKey};
        if (is_null($foreignKeyValue)) {
            return $this->getDefaultFor($this->parent);
        }

        $modelClass = get_class($this->related);
        $resolved = app(MdmRepository::class)->findByModelClass($modelClass, $foreignKeyValue);

        if ($resolved === null && $modelClass === User::class) {
            $resolved = User::query()->whereNull('master_data_id')->find($foreignKeyValue);
        }

        return $resolved ?? $this->getDefaultFor($this->parent);
    }

    public function addEagerConstraints(array $models): void
    {
        $this->mdmEagerKeys = $this->getEagerModelKeys($models);
    }

    public function getEager(): Collection
    {
        if ($this->mdmEagerKeys === []) {
            return $this->related->newCollection();
        }

        $modelClass = get_class($this->related);
        $found = app(MdmRepository::class)->findManyByModelClass($modelClass, $this->mdmEagerKeys);

        if ($modelClass === User::class) {
            $missingIds = array_values(array_diff(
                array_map('intval', $this->mdmEagerKeys),
                array_map('intval', array_keys($found))
            ));
            if ($missingIds !== []) {
                foreach (User::query()->whereNull('master_data_id')->whereIn('id', $missingIds)->get() as $localUser) {
                    $found[(int) $localUser->id] = $localUser;
                }
            }
        }

        return $this->related->newCollection(array_values($found));
    }
}
