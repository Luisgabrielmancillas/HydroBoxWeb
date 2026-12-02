@if ($messages->hasMorePages())
    <button class="hb-chat-older" type="button" data-chat-page="{{ $messages->nextPageUrl() }}">Ver mensajes anteriores</button>
@endif
@if ($messages->currentPage() > 1)
    <button class="hb-chat-older" type="button" data-chat-page="{{ $messages->previousPageUrl() }}">Ver mensajes más recientes</button>
@endif

@forelse ($messages->getCollection()->reverse() as $message)
    @php
        $mine = (int) $message->from_id === (int) $user->id;
        $attachment = json_decode($message->attachment ?? '', true);
    @endphp
    <article class="hb-chat-message {{ $mine ? 'hb-chat-mine' : '' }}">
        <div class="hb-chat-bubble">
            @if ($message->body !== null && $message->body !== '')
                <p>{{ html_entity_decode($message->body, ENT_QUOTES, 'UTF-8') }}</p>
            @endif
            @if (isset($attachment['new_name'], $attachment['old_name']))
                <a href="{{ route(config('chatify.attachments.download_route_name'), $attachment['new_name']) }}">
                    <i class="ri-download-2-line" aria-hidden="true"></i>
                    {{ html_entity_decode($attachment['old_name'], ENT_QUOTES, 'UTF-8') }}
                </a>
            @endif
        </div>
        <div class="hb-chat-message-meta">
            <time datetime="{{ $message->created_at?->toIso8601String() }}">{{ $message->created_at?->format('d/m/Y · H:i') }}</time>
            @if ($mine)
                <form method="post" action="{{ route('chat.delete', [$peer->id, $message->id]) }}" data-chat-delete>
                    @csrf
                    @method('DELETE')
                    <button class="hb-chat-icon" type="submit" aria-label="Eliminar mensaje" title="Eliminar mensaje">
                        <i class="ri-delete-bin-line" aria-hidden="true"></i>
                    </button>
                </form>
            @endif
        </div>
    </article>
@empty
    <p class="hb-chat-muted">Aún no hay mensajes en esta conversación.</p>
@endforelse
