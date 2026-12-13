<?php

namespace App\Services;

use App\Models\Chat;
use App\Models\FileManager;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Owner <-> tenant messaging. An owner can talk to their own tenants, a tenant to their
 * own landlord, and nobody else. Attachments live on the private "local" disk and are
 * only served to the two people in the conversation.
 */
class ChatService
{
    public const PAGE = 50;
    public const ONLINE_SECONDS = 45;

    public const IMAGE_MIMES = 'jpg,jpeg,png,gif,webp';
    public const FILE_MIMES = 'pdf,doc,docx,xls,xlsx,csv,txt,ppt,pptx,zip,rtf,odt,ods';
    public const IMAGE_MAX_KB = 10240;
    public const FILE_MAX_KB = 15360;
    public const AUDIO_MIMES = 'webm,weba,ogg,oga,mp4,m4a,mp3,mpga,wav,aac';
    public const AUDIO_MAX_KB = 10240;

    private ?Collection $contacts = null;

    private const COLOURS = ['#6366f1', '#0ea5e9', '#10b981', '#f59e0b', '#ec4899', '#a855f7', '#f97316', '#14b8a6', '#ef4444', '#3b82f6'];

    /** Everyone the logged-in user may message, with their last message and unread count, newest first. */
    public function contacts(): Collection
    {
        if ($this->contacts !== null) {
            return $this->contacts;
        }

        $me = (object) ['id' => $this->meId()];
        $isTenant = $this->isTenant();

        if ($isTenant) {
            $rows = DB::table('tenants')
                ->join('users', 'users.id', '=', 'tenants.owner_user_id')
                ->leftJoin('properties', 'properties.id', '=', 'tenants.property_id')
                ->where('tenants.user_id', $me->id)
                ->whereNull('tenants.deleted_at')->whereNull('users.deleted_at')->where('users.status', 1)
                ->select('users.id', 'users.first_name', 'users.last_name', 'users.last_seen', DB::raw('NULL as image_id'),
                    'properties.name as property_name', DB::raw('NULL as unit_name'), DB::raw('NULL as tenant_id'))
                ->get();
        } else {
            $rows = DB::table('tenants')
                ->join('users', 'users.id', '=', 'tenants.user_id')
                ->leftJoin('properties', 'properties.id', '=', 'tenants.property_id')
                ->leftJoin('property_units', 'property_units.id', '=', 'tenants.unit_id')
                ->where('tenants.owner_user_id', $me->id)
                ->where('users.role', USER_ROLE_TENANT)
                ->whereNull('tenants.deleted_at')->whereNull('users.deleted_at')->where('users.status', 1)
                ->orderByRaw('tenants.status = ? DESC', [TENANT_STATUS_ACTIVE])
                ->orderByDesc('tenants.id')
                ->select('users.id', 'users.first_name', 'users.last_name', 'users.last_seen', 'tenants.image_id',
                    'properties.name as property_name', 'property_units.unit_name', 'tenants.id as tenant_id')
                ->get();
        }
        $rows = $rows->unique('id')->values();
        $ids = $rows->pluck('id')->all();

        $images = FileManager::whereIn('id', $rows->pluck('image_id')->filter()->all())->get()->keyBy('id');

        $lastIds = $ids ? Chat::where(function ($q) use ($me, $ids) {
            $q->where(fn ($q) => $q->where('sender_id', $me->id)->whereIn('receiver_id', $ids))
                ->orWhere(fn ($q) => $q->where('receiver_id', $me->id)->whereIn('sender_id', $ids));
        })
            ->selectRaw('MAX(id) as last_id, CASE WHEN sender_id = ? THEN receiver_id ELSE sender_id END as other_id', [$me->id])
            ->groupBy('other_id')
            ->pluck('last_id', 'other_id') : collect();
        $last = Chat::whereIn('id', $lastIds->values()->all())->get()->keyBy('id');

        $unread = $ids ? Chat::where('receiver_id', $me->id)->where('is_seen', 0)->whereIn('sender_id', $ids)
            ->groupBy('sender_id')->selectRaw('sender_id, COUNT(*) as n')->pluck('n', 'sender_id') : collect();

        $this->contacts = $rows->map(function ($row) use ($images, $lastIds, $last, $unread, $isTenant, $me) {
            $name = trim($row->first_name . ' ' . $row->last_name) ?: __('Unnamed');
            $image = $row->image_id && isset($images[$row->image_id])
                ? getFileUrl($images[$row->image_id]->folder_name, $images[$row->image_id]->file_name) : null;
            $lastChat = isset($lastIds[$row->id]) ? ($last[$lastIds[$row->id]] ?? null) : null;
            $place = $isTenant
                ? trim(__('Landlord') . ($row->property_name ? ' · ' . $row->property_name : ''))
                : implode(' · ', array_filter([$row->unit_name, $row->property_name]));

            return (object) [
                'id' => (int) $row->id,
                'name' => $name,
                'initials' => $this->initials($name),
                'colour' => self::COLOURS[$row->id % count(self::COLOURS)],
                'image' => $image,
                'subtitle' => $place,
                'preview' => $lastChat ? $lastChat->preview() : '',
                'from_me' => $lastChat && (int) $lastChat->sender_id === (int) $me->id,
                'last_seen_by_them' => $lastChat && (int) $lastChat->is_seen === 1,
                'ts' => $lastChat ? $lastChat->created_at->timestamp : 0,
                'time' => $lastChat ? $this->listTime(self::local($lastChat->created_at)) : '',
                'unread' => (int) ($unread[$row->id] ?? 0),
                'presence' => $this->presence($row->last_seen),
                'profile' => $row->tenant_id ? route('owner.tenant.details', [$row->tenant_id, 'tab' => 'profile']) : null,
            ];
        })->sortBy([['ts', 'desc'], ['name', 'asc']])->values();

        return $this->contacts;
    }

    public function contact(int $id): ?object
    {
        return $this->contacts()->firstWhere('id', $id);
    }

    public function totalUnread(): int
    {
        return Chat::where('receiver_id', $this->meId())->where('is_seen', 0)->count();
    }

    /** Messages with one contact: the latest page, the page before $beforeId, or everything after $afterId. */
    public function messages(int $otherId, ?int $beforeId = null, ?int $afterId = null): array
    {
        $me = $this->meId();
        $query = Chat::where(function ($q) use ($me, $otherId) {
            $q->where(fn ($q) => $q->where('sender_id', $me)->where('receiver_id', $otherId))
                ->orWhere(fn ($q) => $q->where('sender_id', $otherId)->where('receiver_id', $me));
        });

        if ($afterId) {
            return ['chats' => $query->where('id', '>', $afterId)->orderBy('id')->limit(200)->get(), 'has_more' => false];
        }
        if ($beforeId) {
            $query->where('id', '<', $beforeId);
        }
        $chats = $query->orderByDesc('id')->limit(self::PAGE + 1)->get();
        $hasMore = $chats->count() > self::PAGE;

        return ['chats' => $chats->take(self::PAGE)->reverse()->values(), 'has_more' => $hasMore];
    }

    public function markSeen(int $otherId): void
    {
        Chat::where('sender_id', $otherId)->where('receiver_id', $this->meId())->where('is_seen', 0)->update(['is_seen' => 1]);
    }

    /** Highest id of my messages the other person has read, so their ticks can turn. */
    public function seenUpTo(int $otherId): int
    {
        return (int) Chat::where('sender_id', $this->meId())->where('receiver_id', $otherId)->where('is_seen', 1)->max('id');
    }

    /** Record that the user is on the chat page, at most every 20 seconds. */
    public function touchPresence(): void
    {
        $user = auth()->user();
        if (!$user->last_seen || Carbon::parse($user->last_seen)->lt(now()->subSeconds(20))) {
            DB::table('users')->where('id', $user->id)->update(['last_seen' => now()]);
        }
    }

    public function send(Request $request): Chat
    {
        $type = $request->input('type', Chat::TYPE_TEXT);
        $rules = [
            'receiver_id' => 'required|integer',
            'type' => 'required|in:text,image,file,location,audio',
            'message' => ($type === Chat::TYPE_TEXT ? 'required' : 'nullable') . '|string|max:4000',
        ];
        if ($type === Chat::TYPE_IMAGE) {
            $rules['file'] = 'required|file|image|mimes:' . self::IMAGE_MIMES . '|max:' . self::IMAGE_MAX_KB;
        } elseif ($type === Chat::TYPE_FILE) {
            $rules['file'] = 'required|file|mimes:' . self::FILE_MIMES . '|max:' . self::FILE_MAX_KB;
        } elseif ($type === Chat::TYPE_AUDIO) {
            $rules['file'] = 'required|file|mimes:' . self::AUDIO_MIMES . '|max:' . self::AUDIO_MAX_KB;
            $rules['duration'] = 'nullable|integer|min:0|max:3600';
        } elseif ($type === Chat::TYPE_LOCATION) {
            $rules['latitude'] = 'required|numeric|between:-90,90';
            $rules['longitude'] = 'required|numeric|between:-180,180';
            $rules['location_label'] = 'nullable|string|max:120';
        }
        $request->validate($rules, [
            'message.required' => __('Type a message first.'),
            'file.image' => __('That file is not a photo.'),
            'file.mimes' => $type === Chat::TYPE_IMAGE
                ? __('Photos must be JPG, PNG, GIF or WebP.')
                : ($type === Chat::TYPE_AUDIO ? __('That voice note could not be read. Please record it again.') : __('That type of document cannot be sent. Use PDF, Word, Excel, PowerPoint, text, CSV or ZIP.')),
            'file.max' => $type === Chat::TYPE_FILE ? __('Documents can be up to 15 MB.') : __('That file is too big. The limit is 10 MB.'),
        ]);

        $receiverId = (int) $request->receiver_id;
        if (!$this->contact($receiverId)) {
            throw new Exception(__('You can only message your own tenants or landlord.'));
        }

        $chat = new Chat();
        $chat->sender_id = $this->meId();
        $chat->receiver_id = $receiverId;
        $chat->type = $type;
        $chat->message = trim((string) $request->message) !== '' ? trim((string) $request->message) : null;

        if (in_array($type, [Chat::TYPE_IMAGE, Chat::TYPE_FILE, Chat::TYPE_AUDIO], true)) {
            $file = $request->file('file');
            $chat->file_path = $file->store('chat/' . now()->format('Y/m'), 'local');
            $chat->file_name = Str::limit(basename($file->getClientOriginalName()), 180, '');
            $chat->file_mime = $file->getMimeType();
            $chat->file_size = $file->getSize();
            if ($type === Chat::TYPE_IMAGE && ($dims = @getimagesize($file->getRealPath()))) {
                [$chat->file_width, $chat->file_height] = [min($dims[0], 65535), min($dims[1], 65535)];
            }
            if ($type === Chat::TYPE_AUDIO) {
                $chat->duration = (int) $request->duration ?: null;
                $chat->file_name = __('Voice note') . ' ' . now()->format('Y-m-d H.i') . '.' . ($file->guessExtension() ?: 'webm');
            }
        } elseif ($type === Chat::TYPE_LOCATION) {
            $chat->latitude = round((float) $request->latitude, 7);
            $chat->longitude = round((float) $request->longitude, 7);
            $chat->location_label = trim((string) $request->location_label) ?: null;
        }
        $chat->save();

        return $chat;
    }

    /** The chat row behind an attachment, only if the user is in that conversation. */
    public function attachment(int $id): ?Chat
    {
        $me = $this->meId();
        return Chat::where('id', $id)->whereIn('type', [Chat::TYPE_IMAGE, Chat::TYPE_FILE, Chat::TYPE_AUDIO])->whereNotNull('file_path')
            ->where(fn ($q) => $q->where('sender_id', $me)->orWhere('receiver_id', $me))
            ->first();
    }

    /* ---------- Display helpers used by the views ---------- */

    /** Escape, keep line breaks, and turn web addresses into links. */
    public static function formatText(string $text): string
    {
        $html = nl2br(e($text), false);
        return preg_replace_callback('~\bhttps?://[^\s<]+~i', function ($m) {
            $url = rtrim($m[0], '.,;:!?)');
            $rest = substr($m[0], strlen($url));
            return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . $url . '</a>' . $rest;
        }, $html);
    }

    /** A stored (UTC) time in the zone people read clock times in. */
    public static function local(Carbon $at): Carbon
    {
        return $at->copy()->setTimezone(config('app.display_timezone', 'Africa/Johannesburg'));
    }

    public static function dayLabel(Carbon $at): string
    {
        if ($at->isToday()) {
            return __('Today');
        }
        if ($at->isYesterday()) {
            return __('Yesterday');
        }
        if ($at->gt(now()->subDays(6)->startOfDay())) {
            return $at->translatedFormat('l');
        }
        return $at->translatedFormat($at->isCurrentYear() ? 'j F' : 'j F Y');
    }

    public function listTime(Carbon $at): string
    {
        if ($at->isToday()) {
            return $at->format('H:i');
        }
        if ($at->isYesterday()) {
            return __('Yesterday');
        }
        if ($at->gt(now()->subDays(6)->startOfDay())) {
            return $at->translatedFormat('D');
        }
        return $at->format('d/m/Y');
    }

    /** "online", "last seen today at 14:02", or empty when unknown. */
    public function presence($lastSeen): string
    {
        if (!$lastSeen) {
            return '';
        }
        $at = self::local(Carbon::parse($lastSeen, 'UTC'));
        if ($at->gt(now()->subSeconds(self::ONLINE_SECONDS))) {
            return __('online');
        }
        if ($at->lt(now()->subDays(30))) {
            return '';
        }
        if ($at->isToday()) {
            return __('last seen today at :time', ['time' => $at->format('H:i')]);
        }
        if ($at->isYesterday()) {
            return __('last seen yesterday at :time', ['time' => $at->format('H:i')]);
        }
        return __('last seen :date', ['date' => $at->translatedFormat('j M')]);
    }

    /**
     * Four OpenStreetMap tiles around a point, placed so the point sits in the middle of a
     * $w x $h box. Each item is [url, left, top] in pixels.
     */
    public static function mapTiles(float $lat, float $lng, int $w = 260, int $h = 150, int $zoom = 16): array
    {
        $n = 2 ** $zoom;
        $x = ($lng + 180) / 360 * $n;
        $rad = deg2rad(max(-85, min(85, $lat)));
        $y = (1 - log(tan($rad) + 1 / cos($rad)) / M_PI) / 2 * $n;
        $x0 = ($x - floor($x)) < 0.5 ? floor($x) - 1 : floor($x);
        $y0 = ($y - floor($y)) < 0.5 ? floor($y) - 1 : floor($y);
        $px = ($x - $x0) * 256;
        $py = ($y - $y0) * 256;

        $tiles = [];
        foreach ([0, 1] as $dx) {
            foreach ([0, 1] as $dy) {
                $tx = ((int) $x0 + $dx + $n) % $n;
                $tiles[] = [
                    'https://tile.openstreetmap.org/' . $zoom . '/' . $tx . '/' . ((int) $y0 + $dy) . '.png',
                    round($w / 2 - $px + $dx * 256),
                    round($h / 2 - $py + $dy * 256),
                ];
            }
        }
        return $tiles;
    }

    public static function fileKind(?string $name): string
    {
        $ext = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
        return match (true) {
            $ext === 'pdf' => 'pdf',
            in_array($ext, ['doc', 'docx', 'rtf', 'odt', 'txt'], true) => 'doc',
            in_array($ext, ['xls', 'xlsx', 'csv', 'ods'], true) => 'sheet',
            in_array($ext, ['ppt', 'pptx'], true) => 'slides',
            $ext === 'zip' => 'zip',
            default => 'other',
        };
    }

    /** Who "me" is in chats: tenants are themselves; an owner's team members share the owner's inbox. */
    public function meId(): int
    {
        return $this->isTenant() ? (int) auth()->id() : (int) getOwnerUserId();
    }

    public function isTenant(): bool
    {
        return (int) auth()->user()->role === USER_ROLE_TENANT;
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name));
        $first = mb_substr($parts[0] ?? '', 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';
        return mb_strtoupper($first . $last) ?: '?';
    }
}
