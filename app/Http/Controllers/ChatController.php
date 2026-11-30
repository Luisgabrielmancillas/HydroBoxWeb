<?php

namespace App\Http\Controllers;

use App\Models\ChFavorite;
use App\Models\ChMessage;
use App\Models\User;
use App\Support\ChatContacts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ChatController extends Controller
{
    public function index(Request $request, ?int $id = null)
    {
        $user = $request->user();
        $favorites = ChFavorite::query()->where('user_id', $user->id)->pluck('favorite_id');
        $contacts = ChatContacts::for($user)->orderBy('name')->orderBy('id')->get()
            ->sortByDesc(fn (User $contact) => $favorites->contains($contact->id));
        $peer = $id === null ? ($user->isUser() ? $contacts->first() : null) : $contacts->find($id);
        abort_if($id !== null && $peer === null, 404);

        return view('chat.index', compact('user', 'contacts', 'peer', 'favorites'));
    }

    public function messages(Request $request, int $id)
    {
        $user = $request->user();
        $peer = ChatContacts::for($user)->findOrFail($id);
        $messages = $this->thread($user, $peer)->latest()->orderByDesc('id')->simplePaginate(40);
        $incoming = $messages->getCollection()->where('to_id', $user->id)->modelKeys();
        ChMessage::query()->whereKey($incoming)->where('to_id', $user->id)->where('seen', false)->update(['seen' => true]);

        return response()->view('chat.messages', compact('messages', 'user', 'peer'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function send(Request $request, int $id)
    {
        $user = $request->user();
        $peer = ChatContacts::for($user)->findOrFail($id);
        $extensions = [...config('chatify.attachments.allowed_images'), ...config('chatify.attachments.allowed_files')];
        $fields = $request->validate([
            'message' => ['nullable', 'required_without:file', 'string', 'max:5000'],
            'file' => ['nullable', 'file', 'mimes:'.implode(',', $extensions), 'max:'.(1024 * (int) config('chatify.attachments.max_upload_size'))],
        ], [
            'message.required_without' => 'Escribe un mensaje o agrega un archivo.',
            'message.string' => 'Escribe el mensaje como texto.',
            'message.max' => 'El mensaje es demasiado largo.',
            'file.file' => 'Selecciona un archivo válido.',
            'file.mimes' => 'Ese tipo de archivo no está permitido.',
            'file.max' => 'El archivo supera el tamaño permitido.',
            'file.uploaded' => 'No se pudo cargar el archivo.',
        ]);
        $body = htmlentities(trim($fields['message'] ?? ''), ENT_QUOTES, 'UTF-8');
        if (mb_strlen($body) > 5000) {
            throw ValidationException::withMessages(['message' => 'El mensaje es demasiado largo.']);
        }

        $path = null;
        $message = new ChMessage;
        $message->from_id = $user->id;
        $message->to_id = $peer->id;
        $message->body = $body;
        if ($file = $request->file('file')) {
            $path = $file->store('chatify-private', 'local');
            abort_unless(is_string($path), 503, 'No se pudo guardar el archivo.');
            $message->attachment = json_encode([
                'new_name' => basename($path),
                'old_name' => mb_substr($file->getClientOriginalName(), 0, 100),
                'private' => true,
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        try {
            $message->save();
        } catch (\Throwable $error) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        return redirect()->route('user', $peer->id);
    }

    public function destroy(Request $request, int $id, string $message)
    {
        $user = $request->user();
        $peer = ChatContacts::for($user)->findOrFail($id);
        $entry = $this->thread($user, $peer)->where('from_id', $user->id)->findOrFail($message);
        $attachment = json_decode($entry->attachment ?? '', true);
        $entry->delete();
        if (is_array($attachment) && ($attachment['private'] ?? false)) {
            Storage::disk('local')->delete('chatify-private/'.basename($attachment['new_name']));
        }

        return redirect()->route('user', $peer->id);
    }

    public function favorite(Request $request, int $id)
    {
        $user = $request->user();
        $peer = ChatContacts::for($user)->findOrFail($id);
        $values = ['user_id' => $user->id, 'favorite_id' => $peer->id];
        if ($request->boolean('favorite')) {
            ChFavorite::query()->firstOrCreate($values);
        } else {
            ChFavorite::query()->where($values)->delete();
        }

        return redirect()->route('user', $peer->id);
    }

    public function download(Request $request, string $fileName)
    {
        $user = $request->user();
        $contacts = ChatContacts::for($user)->select('id');
        $candidates = ChMessage::query()->whereNotNull('attachment')->where('attachment', 'like', '%'.$fileName.'%')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $out) => $out->where('from_id', $user->id)->whereIn('to_id', clone $contacts))
                ->orWhere(fn (Builder $in) => $in->where('to_id', $user->id)->whereIn('from_id', $contacts)));
        foreach ($candidates->cursor() as $message) {
            $attachment = json_decode($message->attachment, true);
            if (($attachment['new_name'] ?? null) === $fileName) {
                $private = $attachment['private'] ?? false;
                $disk = Storage::disk($private ? 'local' : config('chatify.storage_disk_name'));
                $path = ($private ? 'chatify-private' : config('chatify.attachments.folder')).'/'.$fileName;
                abort_unless($disk->exists($path), 404);

                return $disk->download($path);
            }
        }

        abort(404);
    }

    private function thread(User $user, User $peer): Builder
    {
        return ChMessage::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $out) => $out->where('from_id', $user->id)->where('to_id', $peer->id))
            ->orWhere(fn (Builder $in) => $in->where('from_id', $peer->id)->where('to_id', $user->id)));
    }
}
