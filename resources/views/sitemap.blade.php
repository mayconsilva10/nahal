{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
@foreach ($pages as $versions)
@foreach ($versions as $url)
    <url>
        <loc>{{ $url }}</loc>
@foreach ($versions as $alternateLocale => $alternateUrl)
        <xhtml:link rel="alternate" hreflang="{{ str_replace('_', '-', $alternateLocale) }}" href="{{ $alternateUrl }}"/>
@endforeach
        <xhtml:link rel="alternate" hreflang="x-default" href="{{ $versions['pt_BR'] }}"/>
    </url>
@endforeach
@endforeach
</urlset>
