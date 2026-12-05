<?php

namespace App\Models\Concerns;

use App\Support\Reference;
use LogicException;

/**
 * Gives a model its reference number when it is created (PB-68): `ref` = REFERENCE_PREFIX plus
 * six random characters (App\Support\Reference). A model declares only its prefix:
 *
 *   use HasReference;
 *   public const REFERENCE_PREFIX = 'CMP';
 *
 * A reference is never changed afterwards; it is not mass-assignable, so it can't be sent in.
 *
 * Reading `ref` from a saved row that has no `ref` column loaded throws instead of returning
 * null: either the PB-68 migration hasn't run on this database (the pages would otherwise show
 * blank references), or a query selected columns without it. Both are mistakes to fix, not to
 * hide.
 */
trait HasReference
{
    public static function bootHasReference(): void
    {
        static::creating(function (self $model) {
            if (empty($model->getAttribute('ref'))) {
                $model->setAttribute('ref', Reference::generate(static::REFERENCE_PREFIX));
            }
        });
    }

    public function getRefAttribute(?string $value): ?string
    {
        if ($this->exists && ! array_key_exists('ref', $this->getAttributes())) {
            throw new LogicException(static::class.' was loaded without its ref column. If the column is missing, run php artisan migrate (PB-68).');
        }

        return $value;
    }

    /** Find a record by its reference, e.g. Campaign::findByRef('CMP-7K2Q9D'). */
    public static function findByRef(string $ref): ?static
    {
        return static::query()->where('ref', $ref)->first();
    }
}
