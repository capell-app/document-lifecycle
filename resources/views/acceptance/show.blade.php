<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    />
    <meta
        name="robots"
        content="noindex,nofollow"
    />
    <meta
        name="referrer"
        content="no-referrer"
    />
    <title>
        {{ __('capell-document-lifecycle::acceptance.page_title', ['title' => $title]) }}
    </title>
    <style>
        body { font-family: system-ui, sans-serif; line-height: 1.5; margin: 0; padding: 1rem; color: #1f2933; background: #fff; }
        main { max-width: 46rem; margin: 0 auto; }
        .document-text { border: 1px solid #cbd2d9; padding: 1rem; max-height: 60vh; overflow: auto; }
        .status { padding: 0.75rem 1rem; border-left: 4px solid #2f855a; background: #f0fff4; }
        .error { color: #9b2c2c; }
        button { margin-top: 1rem; padding: 0.6rem 1.2rem; font: inherit; }
    </style>
</head>
<body>
    <main>
        <h1>{{ $title }}</h1>
        @if ($returnPath !== null)
            <p>{{ __('capell-document-lifecycle::acceptance.required') }}</p>
        @endif
        @if ($interruptedWrite)
            <p class="status" role="status">{{ __('capell-document-lifecycle::acceptance.write_interrupted') }}</p>
        @endif
        <p>{{ __('capell-document-lifecycle::acceptance.version', ['version' => $versionLabel, 'date' => $publishedAt->toFormattedDateString()]) }}</p>

        @if (session('capell_document_acceptance_status'))
            <p class="status" role="status">{{ session('capell_document_acceptance_status') }}</p>
        @endif

        @if ($errors->any())
            <div
                class="error"
                role="alert"
            >
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        @if ($lines !== [])
            <h2>
                {{ __('capell-document-lifecycle::acceptance.text_heading') }}
            </h2>
            <div
                class="document-text"
                tabindex="0"
            >
                @foreach ($lines as $line)
                    <p>{{ $line }}</p>
                @endforeach
            </div>
        @else
            <p>{{ __('capell-document-lifecycle::acceptance.errors.no_publication') }}</p>
        @endif

        @if ($alreadyAccepted)
            <p class="status">{{ __('capell-document-lifecycle::acceptance.already_accepted', ['version' => $versionLabel]) }}</p>
            @if ($returnPath !== null)
                <p><a href="{{ $returnPath }}">{{ __('capell-document-lifecycle::acceptance.continue') }}</a></p>
            @endif
        @elseif ($canAccept)
            <form
                method="post"
                action="{{ $formAction }}"
            >
                @csrf
                <input
                    type="hidden"
                    name="publication"
                    value="{{ $contentHash }}"
                />
                <p>
                    <input
                        type="checkbox"
                        id="confirm"
                        name="confirm"
                        value="1"
                        required
                    />
                    <label
                        for="confirm"
                        >{{ __('capell-document-lifecycle::acceptance.confirm_label', ['title' => $title, 'version' => $versionLabel]) }}</label
                    >
                </p>
                <p>{{ __('capell-document-lifecycle::acceptance.recorded_explanation') }}</p>
                <button type="submit">
                    {{ __('capell-document-lifecycle::acceptance.submit') }}
                </button>
            </form>
        @endif
    </main>
</body>
</html>
