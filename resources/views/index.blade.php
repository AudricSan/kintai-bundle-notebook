@component('layouts.app', ['titre' => __('notebook.page_title')])
    <h1>{{ __('notebook.page_title') }}</h1>
    <p>{{ __('notebook.page_hint') }}</p>

    @if (session('statut'))
        <p role="status">{{ session('statut') }}</p>
    @endif

    @if ($errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $erreur)
                <li>{{ $erreur }}</li>
            @endforeach
        </ul>
    @endif

    @if ($ecriture['organisation'] || $ecriture['magasins'] !== [])
        <section class="card">
            <h2>{{ __('notebook.new') }}</h2>
            <form method="post" action="{{ route('bundle.notebook.store') }}">
                @csrf
                <label for="notebook-contenu">{{ __('notebook.field_content') }}</label>
                <textarea id="notebook-contenu" name="contenu" rows="3" maxlength="{{ \Kintai\Bundles\Notebook\Carnet::LONGUEUR_MAX }}" required>{{ old('contenu') }}</textarea>

                <label for="notebook-magasin">{{ __('notebook.field_store') }}</label>
                <select id="notebook-magasin" name="store_id">
                    @if ($ecriture['organisation'])
                        <option value="">{{ __('notebook.whole_organization') }}</option>
                    @endif
                    @foreach ($ecriture['magasins'] as $id => $nom)
                        <option value="{{ $id }}" @selected((string) old('store_id') === (string) $id)>{{ $nom }}</option>
                    @endforeach
                </select>

                <label for="notebook-expire">{{ __('notebook.field_expires') }}</label>
                <input id="notebook-expire" type="date" name="expire_le" value="{{ old('expire_le') }}">
                <small>{{ __('notebook.field_expires_hint') }}</small>

                <button class="button" type="submit">{{ __('notebook.publish') }}</button>
            </form>
        </section>
    @endif

    <p>
        @if ($avecExpirees)
            <a href="{{ route('bundle.notebook.index') }}">{{ __('notebook.hide_expired') }}</a>
        @else
            <a href="{{ route('bundle.notebook.index', ['expirees' => 1]) }}">{{ __('notebook.show_expired') }}</a>
        @endif
    </p>

    @forelse ($notes as $note)
        <article class="card" id="note-{{ $note->id }}">
            <header>
                @if ($note->epingle)
                    <strong>{{ __('notebook.pinned_badge') }}</strong>
                @endif
                @if ($note->expiree)
                    <strong>{{ __('notebook.expired_badge') }}</strong>
                @endif
                <small>
                    {{ $note->magasin ?? __('notebook.whole_organization') }}
                    · {{ __('notebook.by', ['auteur' => $note->auteur ?? __('notebook.unknown_author')]) }}
                    · {{ \Illuminate\Support\Carbon::parse($note->created_at, 'UTC')->timezone(date_default_timezone_get())->format('Y-m-d H:i') }}
                    @if ($note->date_expiration)
                        · {{ __('notebook.expires_on', ['date' => $note->date_expiration]) }}
                    @endif
                </small>
            </header>

            <p>{!! nl2br(e($note->contenu)) !!}</p>

            @if ($note->peut_epingler)
                <form method="post" action="{{ route('bundle.notebook.pin', $note->id) }}">
                    @csrf
                    <button class="button" type="submit">{{ $note->epingle ? __('notebook.unpin') : __('notebook.pin') }}</button>
                </form>
            @endif

            @if ($note->peut_modifier)
                <details>
                    <summary>{{ __('notebook.edit') }}</summary>
                    <form method="post" action="{{ route('bundle.notebook.update', $note->id) }}">
                        @csrf
                        <label for="notebook-contenu-{{ $note->id }}">{{ __('notebook.field_content') }}</label>
                        <textarea id="notebook-contenu-{{ $note->id }}" name="contenu" rows="3" maxlength="{{ \Kintai\Bundles\Notebook\Carnet::LONGUEUR_MAX }}" required>{{ $note->contenu }}</textarea>
                        <label for="notebook-expire-{{ $note->id }}">{{ __('notebook.field_expires') }}</label>
                        <input id="notebook-expire-{{ $note->id }}" type="date" name="expire_le" value="{{ $note->expiree ? '' : $note->date_expiration }}">
                        <button class="button" type="submit">{{ __('notebook.save') }}</button>
                    </form>
                </details>

                <form method="post" action="{{ route('bundle.notebook.destroy', $note->id) }}">
                    @csrf
                    <button class="button" type="submit" data-confirm="{{ __('notebook.delete_confirm') }}">{{ __('notebook.delete') }}</button>
                </form>
            @endif
        </article>
    @empty
        <p>{{ __('notebook.none') }}</p>
    @endforelse
@endcomponent
