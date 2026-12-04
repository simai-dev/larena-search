{{-- The site's search page (R3, show В1): in the site's template ($shell, from the application's PublicSearchShell) with
     its header and menu, where a documentation's article stands; without one it stands alone. Either way the page loads
     the pinned SIMAI Framework runtime ($assets) and adds no style of its own; the form and the results are $main
     (results.blade.php). --}}
<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,follow">
    <title>{{ __('larena-search::public.title') }}</title>
    @if(is_string($shell['favicon'] ?? null))<link rel="icon" href="{{ $shell['favicon'] }}">@endif
    @foreach($assets as $asset)@if($asset['kind'] === 'css')<link rel="stylesheet" href="{{ $asset['path'] }}" data-larena-asset-key="{{ $asset['key'] }}">@endif @endforeach
    @foreach($assets as $asset)@if($asset['kind'] === 'javascript')<script defer src="{{ $asset['path'] }}" data-larena-asset-key="{{ $asset['key'] }}"></script>@endif @endforeach
</head>
<body class="sf-theme-system">
@if(is_array($shell ?? null))
<div class="container p-y-2">
    @include($shell['view'], ['areas' => $shell['areas'] ?? [], 'documentation' => null, 'main' => $main])
</div>
@else
<main class="container p-y-2">
    {{ $main }}
</main>
@endif
</body>
</html>
