<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $category
 * @property string $title
 * @property string|null $detail
 * @property string|null $note
 * @property string $status
 * @property Carbon $created_at
 */
class SongRequest extends Model
{
    public const NEW = 'new';

    public const ADDED = 'added';

    public const REFUSED = 'refused';

    public const STATUSES = [
        self::NEW => 'Novo',
        self::ADDED => 'Adicionado',
        self::REFUSED => 'Recusado',
    ];

    /** The form is public, so the queue waiting for an answer has a ceiling. */
    public const MAX_NEW = 500;

    protected $attributes = [
        'status' => self::NEW,
    ];

    protected $fillable = [
        'category', 'title', 'detail', 'note', 'status',
    ];
}
