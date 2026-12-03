<section aria-labelledby="widget-notebook-titre">
    <h2 id="widget-notebook-titre">{{ __('notebook.widget_title') }}</h2>

    @forelse ($notes as $note)
        <p>
            @if ($note->epingle)
                <strong>{{ __('notebook.pinned_badge') }}</strong>
            @endif
            {!! nl2br(e($note->contenu)) !!}
            <small>
                {{ $note->magasin ?? __('notebook.whole_organization') }}
                · {{ __('notebook.by', ['auteur' => $note->auteur ?? __('notebook.unknown_author')]) }}
            </small>
        </p>
    @empty
        <p>{{ __('notebook.none') }}</p>
    @endforelse

    <p><a href="{{ route('bundle.notebook.index') }}">{{ __('notebook.see_all') }}</a></p>
</section>
