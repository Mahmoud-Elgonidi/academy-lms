{{-- One click to another role of the same sandbox (Support\RoleSwitcher): in its band ('band') or on the "wrong account" page ('page'). --}}
@php($links = \Modules\Sandbox\Support\RoleSwitcher::links())
@if ($links !== [])
    @if (($style ?? 'band') === 'page')
        <div class="lms-sandbox-roles-page">
            <p>{{ __('sandbox::sandbox.switch') }}</p>
            @foreach ($links as $link)
                @unless ($link['current'])
                    <a class="btn" href="{{ $link['url'] }}">{{ __('sandbox::sandbox.enter_as', ['role' => $link['label']]) }}@if ($link['name']) · {{ $link['name'] }}@endif</a>
                @endunless
            @endforeach
        </div>
    @else
        {{-- Links in a <details>: no script (the panels' CSP refuses inline handlers). --}}
        <details class="lms-sandbox-roles">
            <summary>{{ __('sandbox::sandbox.switch') }} <b>{{ collect($links)->firstWhere('current', true)['label'] ?? '' }}</b></summary>
            <nav>
                @foreach ($links as $link)
                    @if ($link['current'])
                        <span aria-current="true">{{ $link['label'] }}@if ($link['name']) · {{ $link['name'] }}@endif</span>
                    @else
                        <a href="{{ $link['url'] }}">{{ $link['label'] }}@if ($link['name']) · {{ $link['name'] }}@endif</a>
                    @endif
                @endforeach
            </nav>
        </details>
    @endif
@endif
