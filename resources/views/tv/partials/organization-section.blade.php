    <section style="{{ $screen === 4 ? '--tv4-grow: ' . max(1, (int) ceil($section->tv_display_items->count() / (str_contains(mb_strtolower($section->name), 'шаурма') ? 2 : 1))) : '' }}" class="tv-section {{ $screen === 4 && $section->name === 'Лапша WOK' ? 'tv-section--wok' : '' }} {{ $screen === 4 && $section->name === 'Паста' ? 'tv-section--pasta' : '' }} {{ $screen === 4 && str_contains(mb_strtolower($section->name), 'шаурма') ? 'tv-section--shawarma' : '' }} {{ $screen === 4 && str_contains(mb_strtolower($section->name), 'хот-дог') ? 'tv-section--hotdogs' : '' }}">
        <h2 class="tv-section-title">{{ $section->name }}</h2>
        <div class="tv-items">
            @if ($screen === 4 && str_contains(mb_strtolower($section->name), 'шаурма'))
                @php
                    // Группировка по той же схеме, что и на TV1:
                    // стандарт и «больше мяса» отображаются в одной строке.
                    $shawarmaRows = collect();

                    foreach ($section->items as $shawarmaItem) {
                        $isMoreMeat = str_ends_with(
                            mb_strtolower(trim($shawarmaItem->name)),
                            '(больше мяса)'
                        );

                        $baseName = preg_replace('/\\s+/u', ' ', trim(preg_replace(
                            '/\\s*\\(больше мяса\\)\\s*$/iu',
                            '',
                            $shawarmaItem->name
                        )));

                        if (!$shawarmaRows->has($baseName)) {
                            $shawarmaRows->put($baseName, [
                                'standard' => collect(),
                                'more' => collect(),
                            ]);
                        }

                        $row = $shawarmaRows->get($baseName);
                        $row[$isMoreMeat ? 'more' : 'standard']->push($shawarmaItem);
                        $shawarmaRows->put($baseName, $row);
                    }
                @endphp

                @if ($shawarmaRows->isNotEmpty())
                    <div class="tv-shawarma-head">
                        <span></span>
                        @if ($screen === 4)<span></span>@endif
                        <span>СТАНДАРТ</span>
                        <span>БОЛЬШЕ МЯСА</span>
                    </div>
                    @foreach ($shawarmaRows as $baseName => $shawarmaRow)
                        @php
                            $standardItem = $shawarmaRow['standard'];
                            $moreMeatItem = $shawarmaRow['more'];
                            $sourceItem = $standardItem->first() ?? $moreMeatItem->first();
                        @endphp
                        <article class="tv-shawarma-row">
                            @if ($screen === 4)
                                <div class="tv4-item-photo">
                                    <img src="{{ $sourceItem?->image_url ?: asset('images/org/' . $organization->id . '/not-img.jpeg') }}" alt="{{ $baseName }}" loading="lazy" onerror="this.onerror=null;this.src='{{ asset('images/org/' . $organization->id . '/not-img.jpeg') }}';">
                                </div>
                            @endif
                            <div class="tv-shawarma-info">
                                <div class="tv-shawarma-name">{{ $baseName }}</div>
                                @if ($sourceItem && $sourceItem->description)
                                    <div class="tv-shawarma-description">{{ $sourceItem->description }}</div>
                                @endif
                            </div>
                            <div class="tv-shawarma-option">
                                @foreach ($standardItem->sortBy(fn ($variant) => $variant->weight === null ? PHP_FLOAT_MAX : (float) $variant->weight) as $variant)
                                    <div class="tv-shawarma-variant">
                                        <span class="tv-shawarma-weight">{{ $variant->weight !== null ? number_format((float) $variant->weight, 0, ',', ' ') : '' }} {{ $variant->unit }}</span>
                                        <span class="tv-shawarma-price">{{ number_format((float) $variant->price, 0, ',', ' ') }} ₽</span>
                                    </div>
                                @endforeach
                            </div>
                            <div class="tv-shawarma-option">
                                @foreach ($moreMeatItem->sortBy(fn ($variant) => $variant->weight === null ? PHP_FLOAT_MAX : (float) $variant->weight) as $variant)
                                    <div class="tv-shawarma-variant">
                                        <span class="tv-shawarma-weight">{{ $variant->weight !== null ? number_format((float) $variant->weight, 0, ',', ' ') : '' }} {{ $variant->unit }}</span>
                                        <span class="tv-shawarma-price">{{ number_format((float) $variant->price, 0, ',', ' ') }} ₽</span>
                                    </div>
                                @endforeach
                            </div>
                        </article>
                    @endforeach
                @else
                    <div class="tv-item-description">Скоро в меню</div>
                @endif
            @else
                @forelse ($section->tv_display_items as $item)
                    <article class="tv-item">
                        @if ($screen === 4)
                            <div class="tv4-item-photo">
                                <img src="{{ $item->image_url ?: asset('images/org/' . $organization->id . '/not-img.jpeg') }}" alt="{{ $item->name }}" loading="lazy" onerror="this.onerror=null;this.src='{{ asset('images/org/' . $organization->id . '/not-img.jpeg') }}';">
                            </div>
                        @endif
                        <div>
                            <div class="tv-item-name">{{ $item->name }}</div>
                            @if ($item->description)
                                <div class="tv-item-description">{{ $item->description }}</div>
                            @endif
                        </div>
                        <div class="tv-item-variants">
                            @foreach ($item->variants as $variant)
                                <div class="tv-item-meta">
                                    @if ($variant->weight !== null || $variant->unit)
                                        <span class="tv-item-weight">{{ $variant->weight !== null ? number_format((float) $variant->weight, 0, ',', ' ') : '' }} {{ $variant->unit }}</span>
                                    @endif
                                    <span class="tv-item-price">{{ number_format((float) $variant->price, 0, ',', ' ') }} ₽</span>
                                </div>
                            @endforeach
                        </div>
                    </article>
                @empty
                    <div class="tv-item-description">Скоро в меню</div>
                @endforelse
            @endif
        </div>
    </section>
