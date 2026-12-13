<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Chat extends Model
{
    use SoftDeletes;

    public const TYPE_TEXT = 'text';
    public const TYPE_IMAGE = 'image';
    public const TYPE_FILE = 'file';
    public const TYPE_LOCATION = 'location';
    public const TYPE_AUDIO = 'audio';

    protected $fillable = [
        'sender_id',
        'receiver_id',
        'message',
        'is_seen',
        'type',
        'file_path',
        'file_name',
        'file_mime',
        'file_size',
        'file_width',
        'file_height',
        'latitude',
        'longitude',
        'location_label',
        'duration',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }

    /** Message text as typed. Older rows were stored HTML-escaped, so undo that once. */
    public function plainText(): string
    {
        return htmlspecialchars_decode((string) $this->message, ENT_QUOTES);
    }

    /** One line for the contact list, e.g. "📷 Photo" or the start of the text. */
    public function preview(): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $this->plainText()));
        switch ($this->type) {
            case self::TYPE_IMAGE:
                return '📷 ' . ($text !== '' ? $text : __('Photo'));
            case self::TYPE_FILE:
                return '📄 ' . ($this->file_name ?: __('Document'));
            case self::TYPE_AUDIO:
                return '🎤 ' . __('Voice note') . ($this->duration ? ' (' . self::clock($this->duration) . ')' : '');
            case self::TYPE_LOCATION:
                return '📍 ' . ($this->location_label ?: __('Location'));
        }
        return $text;
    }

    public static function clock(int $seconds): string
    {
        return intdiv($seconds, 60) . ':' . str_pad($seconds % 60, 2, '0', STR_PAD_LEFT);
    }

    public function sizeLabel(): string
    {
        $size = (int) $this->file_size;
        if ($size >= 1048576) {
            return round($size / 1048576, 1) . ' MB';
        }
        return max(1, round($size / 1024)) . ' KB';
    }
}
