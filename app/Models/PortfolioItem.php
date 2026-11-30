<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PortfolioItem extends Model
{
    protected $fillable = [
        'portfolio_id',
        'status_id',
        'position',
    ];

    public function portfolio()
    {
        return $this->belongsTo(Portfolio::class);
    }
}
