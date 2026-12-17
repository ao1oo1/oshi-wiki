@foreach (array_filter(array_merge(
    [$entitySeo['jsonLd'] ?? null],
    $entitySeo['jsonLdExtra'] ?? []
)) as $jsonLdItem)
    <script type="application/ld+json">
        {!! json_encode(
            $jsonLdItem,
            JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_HEX_TAG
                | JSON_HEX_AMP
                | JSON_HEX_APOS
                | JSON_HEX_QUOT
        ) !!}
    </script>
@endforeach
