<div class="space-y-4">
    <h3>{{ $comparison->title }}</h3>
    <dl>
        <dt>
            {{ __('capell-document-lifecycle::navigation.comparison.from') }}
        </dt>
        <dd>
            {{ $comparison->fromVersion ?? __('capell-document-lifecycle::navigation.comparison.first') }} {{ $comparison->fromDate }}
        </dd>
        <dt>{{ __('capell-document-lifecycle::navigation.comparison.to') }}</dt>
        <dd>{{ $comparison->toVersion }} {{ $comparison->toDate }}</dd>
    </dl>
    @if (! $comparison->available)
        <p role="status">{{ __('capell-document-lifecycle::navigation.comparison.unavailable') }}</p>
    @else
        @forelse ($comparison->changes as $change)
            <section class="space-y-2">
                <h4>
                    {{ __('capell-document-lifecycle::navigation.comparison.line', ['line' => $change->line]) }}
                </h4>
                @if ($change->before !== null)
                    <p>{{ __('capell-document-lifecycle::navigation.comparison.before') }}</p>
                    <pre
                        class="whitespace-pre-wrap break-all"
                    ><del>{{ $change->before }}</del></pre>
                @endif
                @if ($change->after !== null)
                    <p>{{ __('capell-document-lifecycle::navigation.comparison.after') }}</p>
                    <pre
                        class="whitespace-pre-wrap break-all"
                    ><ins>{{ $change->after }}</ins></pre>
                @endif
            </section>
        @empty
            <p>{{ __('capell-document-lifecycle::navigation.comparison.unchanged') }}</p>
        @endforelse
        @if ($comparison->truncated)
            <p role="status">{{ __('capell-document-lifecycle::navigation.comparison.truncated') }}</p>
        @endif
    @endif
</div>
