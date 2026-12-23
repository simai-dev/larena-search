{{-- The site's search page (R3, show В1): in the site's template ($shell, from the application's PublicSearchShell) with
     its header and menu, where a documentation's article stands; without one it stands alone. In the site's template the
     page loads what the site's pages load ($shell['assets'], the application's own markup when it gives it: the boot
     settings, the core and the sheets the templates draw with), else the pinned SIMAI Framework runtime ($assets); it
     adds no style of its own. The form and the results are $main (results.blade.php). The tab names the site the search is
     on ($shell['site'], T-044), else it reads «Поиск» alone. --}}
<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,follow">
    <title>{{ is_string($shell['site'] ?? null) && trim($shell['site']) !== '' ? __('larena-search::public.title_site', ['site' => trim($shell['site'])]) : __('larena-search::public.title') }}</title>
    @if(is_string($shell['favicon'] ?? null))<link rel="icon" href="{{ $shell['favicon'] }}">@endif
    @if(($shell['assets'] ?? null) instanceof \Illuminate\Contracts\Support\Htmlable)
    {{ $shell['assets'] }}
    @else
    @foreach($assets as $asset)@if($asset['kind'] === 'css')<link rel="stylesheet" href="{{ $asset['path'] }}" data-larena-asset-key="{{ $asset['key'] }}">@endif @endforeach
    @foreach($assets as $asset)@if($asset['kind'] === 'javascript')<script defer src="{{ $asset['path'] }}" data-larena-asset-key="{{ $asset['key'] }}"></script>@endif @endforeach
    @endif
</head>
<body class="sf-theme-system">
@if(is_array($shell ?? null))
<div class="container p-y-2 m-inline-auto">
    @include($shell['view'], ['areas' => $shell['areas'] ?? [], 'documentation' => null, 'main' => $main])
</div>
@else
<main class="container p-y-2 m-inline-auto">
    {{ $main }}
</main>
@endif
</body>
</html>
