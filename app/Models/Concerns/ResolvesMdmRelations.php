<?php

namespace App\Models\Concerns;

use App\Models\Relations\MdmBelongsTo;
use App\Services\MasterData\MdmRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait ResolvesMdmRelations
{
    /**
     * @template TRelatedModel of Model
     * @template TDeclaringModel of Model
     *
     * @param  Builder<TRelatedModel>  $query
     * @param  TDeclaringModel  $child
     * @param  string  $foreignKey
     * @param  string  $ownerKey
     * @param  string  $relation
     * @return BelongsTo<TRelatedModel, TDeclaringModel>
     */
    protected function newBelongsTo(Builder $query, Model $child, $foreignKey, $ownerKey, $relation): BelongsTo
    {
        $repo = app(MdmRepository::class);
        $relatedClass = get_class($query->getModel());

        if ($repo->isLiveMode() && $repo->isMdmModelClass($relatedClass)) {
            return new MdmBelongsTo($query, $child, $foreignKey, $ownerKey, $relation);
        }

        return new BelongsTo($query, $child, $foreignKey, $ownerKey, $relation);
    }
}
