@php
    $entityFaqs = $entitySeo['faqs'] ?? [];
@endphp

@if (! empty($entityFaqs))
    <section
        id="entity-faq"
        class="oshi-card mb-8"
        aria-labelledby="entity-faq-heading"
    >
        <h2 id="entity-faq-heading" class="mb-4 text-2xl font-bold">
            よくある質問
        </h2>

        <dl class="space-y-4">
            @foreach ($entityFaqs as $faq)
                <div class="rounded-2xl bg-[#FFF7FA] p-4">
                    <dt class="font-bold text-[#2D3748]">Q. {{ $faq['question'] }}</dt>
                    <dd class="mt-2 leading-7 text-[#4A5568]">A. {{ $faq['answer'] }}</dd>
                </div>
            @endforeach
        </dl>
    </section>
@endif
