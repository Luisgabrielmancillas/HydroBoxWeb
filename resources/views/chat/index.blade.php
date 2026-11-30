<x-app-layout title="Mensajes · HydroBox">
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/hydrobox-chat.css') }}">
    @endpush

    <section class="hb-chat" aria-labelledby="hb-chat-title" data-hb-chat>
        <header class="hb-chat-heading">
            <h1 id="hb-chat-title">Mensajes</h1>
            <p>{{ $user->isAdmin() ? 'Conversa con el equipo de cultivo.' : 'Habla directamente con el administrador.' }}</p>
        </header>

        <div class="hb-chat-shell">
            <aside class="hb-chat-directory" aria-label="Conversaciones">
                <h2>Conversaciones</h2>
                @if ($contacts->count() > 1)
                    <label class="hb-chat-search">
                        <i class="ri-search-line" aria-hidden="true"></i>
                        <input type="search" placeholder="Buscar por nombre" aria-label="Buscar por nombre" data-chat-search>
                    </label>
                @endif
                <div class="hb-chat-contacts">
                    @forelse ($contacts as $contact)
                        <a class="hb-chat-contact" data-chat-name="{{ $contact->name }}" href="{{ route('user', $contact->id) }}"
                           @if ($peer?->is($contact)) aria-current="page" @endif>
                            <span class="hb-chat-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($contact->name), 0, 1)) }}</span>
                            <span class="hb-chat-person">
                                <strong>{{ $contact->name }}</strong>
                                <small>{{ $contact->isAdmin() ? 'Administrador' : 'Trabajador' }}</small>
                            </span>
                            @if ($favorites->contains($contact->id))
                                <i class="ri-star-fill" title="Favorito" aria-label="Favorito"></i>
                            @endif
                        </a>
                    @empty
                        <p class="hb-chat-muted">{{ $user->isAdmin() ? 'Aún no hay trabajadores disponibles.' : 'Por ahora el administrador no está disponible.' }}</p>
                    @endforelse
                </div>
                <p class="hb-chat-muted" data-chat-no-match hidden>Sin coincidencias.</p>
            </aside>

            @if ($peer)
                <section class="hb-chat-thread" aria-label="Conversación con {{ $peer->name }}">
                    <header class="hb-chat-thread-header">
                        <span class="hb-chat-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($peer->name), 0, 1)) }}</span>
                        <div class="hb-chat-person">
                            <h2>{{ $peer->name }}</h2>
                            <small>{{ $peer->isAdmin() ? 'Administrador' : 'Trabajador' }}</small>
                        </div>
                        @php($favorite = $favorites->contains($peer->id))
                        @if ($user->isAdmin())
                            <form method="post" action="{{ route('chat.favorite', $peer->id) }}">
                                @csrf
                                <button class="hb-chat-icon" type="submit" name="favorite" value="{{ $favorite ? 0 : 1 }}"
                                        aria-label="{{ $favorite ? 'Quitar de favoritos' : 'Marcar como favorito' }}"
                                        title="{{ $favorite ? 'Quitar de favoritos' : 'Marcar como favorito' }}">
                                    <i class="{{ $favorite ? 'ri-star-fill' : 'ri-star-line' }}" aria-hidden="true"></i>
                                </button>
                            </form>
                        @endif
                    </header>
                    <div class="hb-chat-log" data-chat-log="{{ route('chat.messages', $peer->id) }}" aria-label="Historial de mensajes" tabindex="0">
                        <p class="hb-chat-muted">Cargando conversación…</p>
                    </div>
                    <p class="hb-chat-status" role="status" data-chat-status hidden></p>
                    @if ($errors->any())
                        <p class="hb-chat-status" role="alert">{{ $errors->first() }}</p>
                    @endif
                    <form class="hb-chat-compose" method="post" enctype="multipart/form-data" action="{{ route('chat.send', $peer->id) }}">
                        @csrf
                        <label class="hb-chat-icon hb-chat-attach" title="Adjuntar archivo">
                            <i class="ri-attachment-2" aria-hidden="true"></i>
                            <input class="sr-only" type="file" name="file" aria-label="Adjuntar archivo" data-chat-file>
                        </label>
                        <textarea name="message" rows="2" maxlength="5000" placeholder="Escribe un mensaje" aria-label="Mensaje">{{ old('message') }}</textarea>
                        <button class="hb-chat-send" type="submit"><i class="ri-send-plane-2-line" aria-hidden="true"></i> Enviar</button>
                        <span class="hb-chat-filename" data-chat-file-name hidden></span>
                    </form>
                </section>
            @else
                <div class="hb-chat-empty">
                    <i class="ri-chat-3-line" aria-hidden="true"></i>
                    <p>Elige una conversación para comenzar.</p>
                </div>
            @endif
        </div>
    </section>
    <script src="{{ asset('js/hydrobox-chat.js') }}" defer></script>
</x-app-layout>
