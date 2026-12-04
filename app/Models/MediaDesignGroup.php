<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class MediaDesignGroup extends Model
{
    protected $fillable = ['name','slug','description','tags','published'];
    protected $casts = ['published'=>'boolean'];
    public function images(): HasMany { return $this->hasMany(MediaLibraryImage::class, 'design_group_id')->where('is_design', true); }
}
