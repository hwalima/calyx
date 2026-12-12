<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Property extends Model
{
    use HasFactory, SoftDeletes;

    public function scopeActive($query)
    {
        return $query->whereStatus(ACTIVE);
    }

    public function tenants()
    {
        return $this->hasMany(Tenant::class, 'property_id', 'id');
    }

    public function maintainers()
    {
        return $this->hasMany(Maintainer::class, 'property_id', 'id');
    }

    public function propertyDetail(): HasOne
    {
        return $this->hasOne(PropertyDetail::class);
    }

    public function propertyImages(): HasMany
    {
        return $this->hasMany(PropertyImage::class);
    }

    public function propertyUnits(): HasMany
    {
        return $this->hasMany(PropertyUnit::class, 'property_id', 'id')->select('id', 'unit_name', 'property_id');
    }

    public function getThumbnailImageAttribute()
    {
        if ($this->fileAttachThumbnail) {
            return $this->fileAttachThumbnail->FileUrl;
        }
        return asset('assets/images/no-image.jpg');
    }

    public function fileAttachThumbnail()
    {
        return $this->hasOne(FileManager::class, 'id', 'thumbnail_image_id')->select('id', 'folder_name', 'file_name', 'origin_type', 'origin_id');
    }

    public function getHasThumbnailAttribute(): bool
    {
        return !is_null($this->fileAttachThumbnail);
    }

    /**
     * The full address as one search string for a map: street address plus
     * city, province, postal code and country, skipping any part the street
     * address already contains. Works both for queries that join
     * property_details onto the property and for the propertyDetail relation.
     */
    public function getMapQueryAttribute(): string
    {
        $detail = array_key_exists('address', $this->attributes) ? (object) $this->attributes : $this->propertyDetail;
        if (is_null($detail)) {
            return '';
        }

        $address = trim((string) ($detail->address ?? ''));
        $parts = $address === '' ? [] : [$address];
        foreach (['city_id', 'state_id', 'zip_code', 'country_id'] as $field) {
            $value = trim((string) ($detail->$field ?? ''));
            // Old records may hold numeric ids here; only postal codes may be numbers.
            if ($value === '' || ($field !== 'zip_code' && is_numeric($value))) {
                continue;
            }
            if (stripos(implode(', ', $parts), $value) === false) {
                $parts[] = $value;
            }
        }

        return implode(', ', $parts);
    }

    public function getMapEmbedUrlAttribute(): ?string
    {
        $query = $this->map_query;
        return $query === '' ? null : 'https://maps.google.com/maps?q=' . rawurlencode($query) . '&z=15&hl=en&output=embed';
    }

    public function getMapLinkUrlAttribute(): ?string
    {
        $query = $this->map_query;
        return $query === '' ? null : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($query);
    }
}
