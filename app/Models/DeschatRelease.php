<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;

class DeschatRelease extends Model
{
    protected $table = 'deschat_releases';

    protected $fillable = [
        'version',
        'version_code',
        'title',
        'description',
        'ipfs_cid',
        'release_notes_cid',
        'apk_sha256',
        'apk_size',
        'is_required',
        'is_active',
        'released_at',
    ];

    protected $casts = [
        'version_code' => 'integer',
        'apk_size' => 'integer',
        'is_required' => 'boolean',
        'is_active' => 'boolean',
        'released_at' => 'datetime',
    ];
}
