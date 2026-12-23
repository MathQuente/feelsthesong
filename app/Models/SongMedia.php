<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The uploaded clip and cover of a song.
 *
 * @property int $song_id
 * @property string|null $audio_token
 * @property string|null $cover_token
 * @property string|null $audio
 * @property string|null $cover
 */
class SongMedia extends Model
{
    protected $table = 'song_media';

    protected $primaryKey = 'song_id';

    public $incrementing = false;

    protected $fillable = ['audio_token', 'cover_token', 'audio', 'cover'];
}
