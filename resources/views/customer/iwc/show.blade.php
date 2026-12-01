@extends('layouts.app')

@section('title', $product->getLocalizedName('tr') . ' — IWC Rezervasyon')

@section('content')
<div class="space-y-6">
    <!-- Breadcrumb & Back Button -->
    <div class="flex items-center justify-between">
        <a href="{{ route('customer.iwc.index') }}" class="inline-flex items-center gap-2 text-xs font-bold text-slate-500 hover:text-slate-900 transition">
            <i class="fa-solid fa-arrow-left"></i>
            <span>Tüm Turlara Dön</span>
        </a>

        <div class="flex items-center gap-2 text-xs text-slate-500 font-medium">
            <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 font-bold border border-emerald-200">
                <i class="fa-solid fa-shield-check text-[10px] mr-1"></i> Ön Provizyon Korumalı
            </span>
            <span class="px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 font-bold border border-indigo-200">
                <i class="fa-brands fa-stripe mr-1"></i> Stripe (EUR)
            </span>
        </div>
    </div>

    @if(session('error'))
        <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-xs font-semibold flex items-center gap-2 shadow-sm">
            <i class="fa-solid fa-circle-exclamation text-red-600 text-base"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-xs space-y-1 shadow-sm">
            <div class="font-bold flex items-center gap-1.5">
                <i class="fa-solid fa-triangle-exclamation text-red-600"></i>
                <span>Lütfen formdaki hataları düzeltin:</span>
            </div>
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
        <!-- Left Column: Product Details & Content Tabs (7 cols) -->
        <div class="lg:col-span-7 space-y-6">
            <!-- Main Hero Card -->
            <div class="glass-card rounded-2xl p-6 md:p-8 bg-white border border-slate-200 space-y-5">
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="px-3 py-1 rounded-full text-xs font-extrabold bg-amber-50 text-amber-700 border border-amber-200 flex items-center gap-1.5">
                        <i class="fa-solid fa-landmark text-[10px]"></i>
                        <span>{{ ucfirst($product->type ?: 'Tur & Deneyim') }}</span>
                    </span>

                    @if(($availabilityType ?? $product->availability_type) === 'time_period')
                        <span class="px-3 py-1 rounded-full text-xs font-extrabold bg-blue-50 text-blue-700 border border-blue-200 flex items-center gap-1.5">
                            <i class="fa-solid fa-calendar-day text-[10px]"></i>
                            <span>Gün Boyu Geçerli (Time Period)</span>
                        </span>
                    @else
                        <span class="px-3 py-1 rounded-full text-xs font-extrabold bg-purple-50 text-purple-700 border border-purple-200 flex items-center gap-1.5">
                            <i class="fa-solid fa-clock text-[10px]"></i>
                            <span>Sabit Saat Slotlu (Time Point)</span>
                        </span>
                    @endif

                    <span class="text-xs font-mono text-slate-400">Ürün ID: #{{ $product->id }}</span>
                </div>

                <h1 class="text-2xl md:text-3xl font-extrabold text-slate-900 tracking-tight leading-snug">
                    {{ $product->getLocalizedName('tr') }}
                </h1>

                @php
                    $descHtml = (string) ($product->getLocalizedDescription('tr') ?? '');
                    $descPlain = trim(html_entity_decode(strip_tags($descHtml), ENT_QUOTES, 'UTF-8'));
                @endphp
                @if($descPlain !== '')
                    <div class="text-sm text-slate-600 leading-relaxed border-l-2 border-amber-500 pl-4 py-1">
                        {!! $descHtml !!}
                    </div>
                @endif
            </div>

            <!-- Contents & Inclusions (Hides empty blocks & renders YouTube <oembed> as responsive iframes) -->
            @php
                $contents = $product->contents_data ?? [];
                $renderedContents = [];
                foreach ($contents as $contentItem) {
                    $title = is_array($contentItem['title'] ?? null)
                        ? ($contentItem['title']['tr'] ?? $contentItem['title']['en'] ?? reset($contentItem['title']))
                        : ($contentItem['title'] ?? 'Bilgi');
                    $rawText = is_array($contentItem['text'] ?? null)
                        ? ($contentItem['text']['tr'] ?? $contentItem['text']['en'] ?? reset($contentItem['text']))
                        : ($contentItem['text'] ?? '');
                    $rawText = (string) $rawText;

                    // Transform CKEditor <oembed url="...youtube..."> into real responsive YouTube iframe
                    $processedHtml = preg_replace_callback(
                        '/<oembed[^>]+url=["\']([^"\']+)["\'][^>]*><\/oembed>/i',
                        function ($m) {
                            $url = $m[1];
                            if (preg_match('/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([A-Za-z0-9_\-]{11})/', $url, $ym)) {
                                $vid = e($ym[1]);
                                return '<div class="relative w-full aspect-video rounded-xl overflow-hidden border border-slate-200 bg-black my-2">'
                                     . '<iframe src="https://www.youtube.com/embed/' . $vid . '" class="w-full h-full" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen loading="lazy"></iframe>'
                                     . '</div>';
                            }
                            return '';
                        },
                        $rawText
                    );

                    // Strip empty <figure class="media"></figure> wrappers left behind if non-YouTube
                    $hasMedia = (bool) preg_match('/<(iframe|img|video)\b/i', $processedHtml);
                    $plainText = trim(preg_replace('/\x{00A0}|\s+/u', ' ', html_entity_decode(strip_tags($processedHtml), ENT_QUOTES, 'UTF-8')));

                    if ($plainText === '' && !$hasMedia) {
                        continue;
                    }

                    $renderedContents[] = [
                        'title' => trim((string) $title) ?: 'Bilgi',
                        'html' => $processedHtml,
                    ];
                }
            @endphp

            @if(!empty($renderedContents))
                <div class="space-y-4">
                    @foreach($renderedContents as $cItem)
                        <div class="glass-card rounded-2xl p-6 bg-white border border-slate-200 space-y-3">
                            <h3 class="text-base font-bold text-slate-900 flex items-center gap-2.5">
                                @if(stripos($cItem['title'], 'cancellation') !== false || stripos($cItem['title'], 'iptal') !== false)
                                    <i class="fa-solid fa-shield-halved text-emerald-600"></i>
                                @elseif(stripos($cItem['title'], 'menu') !== false)
                                    <i class="fa-solid fa-utensils text-amber-600"></i>
                                @elseif(stripos($cItem['title'], 'video') !== false)
                                    <i class="fa-brands fa-youtube text-red-600"></i>
                                @else
                                    <i class="fa-solid fa-circle-info text-blue-600"></i>
                                @endif
                                <span>{{ $cItem['title'] }}</span>
                            </h3>
                            <div class="prose prose-sm text-xs text-slate-600 leading-relaxed max-w-none">
                                {!! $cItem['html'] !!}
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <!-- Right Column: Interactive Booking & Stripe Checkout Box (5 cols) -->
        <div class="lg:col-span-5 sticky top-24">
            <div class="glass-panel rounded-2xl p-6 md:p-7 bg-white border border-slate-200 shadow-lg space-y-6">
                <!-- Header Pricing -->
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 block">Kişi Başı</span>
                        <div class="text-2xl font-black text-slate-900" id="displayUnitPrice">
                            €{{ number_format($product->price, 2) }}
                        </div>
                    </div>
                    <div class="text-right">
                        <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 inline-flex items-center gap-1">
                            <i class="fa-solid fa-credit-card"></i> Kredi Kartı (EUR)
                        </span>
                    </div>
                </div>

                <!-- Booking Form (autocomplete="off" prevents browser from injecting stale tourist info) -->
                <form action="{{ route('customer.iwc.checkout') }}" method="POST" id="bookingForm" autocomplete="off" class="space-y-4">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                    <input type="hidden" name="availability_type" id="productAvailabilityType" value="{{ $availabilityType ?? $product->availability_type ?? 'time_point' }}">
                    <input type="hidden" name="service_time" id="selectedServiceTime" value="{{ ($availabilityType ?? $product->availability_type) === 'time_period' ? '00:00' : old('service_time', '') }}">

                    <!-- Step 1: Select Variant / Package Type -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-2">
                            1. Paket / Menü Seçimi <span class="text-red-500">*</span>
                        </label>
                        <div class="space-y-2">
                            @forelse($variants as $v)
                                @php
                                    $vLabel = is_array($v['label'] ?? null) ? ($v['label']['tr'] ?? $v['label']['en'] ?? reset($v['label'])) : ($v['label'] ?? 'Standart Katılım');
                                    $vLabel = trim((string) $vLabel) !== '' ? trim((string) $vLabel) : ('Seçenek #' . $v['id']);
                                    $vPrice = (float) ($v['price']['amount'] ?? $product->price);
                                    $isChecked = old('product_variant_id') !== null
                                        ? ((string) old('product_variant_id') === (string) $v['id'])
                                        : $loop->first;
                                @endphp
                                <label class="flex items-center justify-between p-3 rounded-xl border border-slate-200 cursor-pointer hover:border-amber-400 transition bg-slate-50 has-[:checked]:bg-amber-50/50 has-[:checked]:border-amber-500">
                                    <div class="flex items-center gap-3">
                                        <input type="radio" name="product_variant_id" value="{{ $v['id'] }}" data-price="{{ $vPrice }}"
                                            class="variant-radio text-amber-600 focus:ring-amber-500" {{ $isChecked ? 'checked' : '' }} onchange="onVariantChanged()">
                                        <div class="text-xs font-bold text-slate-800">{{ $vLabel }}</div>
                                    </div>
                                    <span class="text-xs font-extrabold text-slate-900">€{{ number_format($vPrice, 2) }}</span>
                                </label>
                            @empty
                                <input type="hidden" name="product_variant_id" id="singleVariantInput" value="0" data-price="{{ $product->price }}">
                                <div class="text-xs text-slate-500 italic">Standart Rezervasyon</div>
                            @endforelse
                        </div>
                    </div>

                    <!-- Step 2: Select Date (min = tomorrow in Europe/Istanbul) -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            2. Rezervasyon Tarihi <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                            <input type="date" name="service_date" id="serviceDateInput"
                                min="{{ $minServiceDate }}"
                                value="{{ old('service_date', $minServiceDate) }}"
                                class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-900 focus:outline-none focus:border-amber-500 focus:bg-white transition"
                                onchange="onDateChanged(this.value)" required>
                        </div>
                        <p class="text-[10px] text-slate-400 mt-1">
                            İstanbul saatiyle en erken yarın ({{ $minServiceDate }}) için rezervasyon yapılabilir.
                        </p>
                    </div>

                    <!-- Step 3: Available Time Slots (ONLY for time_point) -->
                    @if(($availabilityType ?? $product->availability_type) === 'time_period')
                        <div class="p-3.5 rounded-xl bg-blue-50/70 border border-blue-200 flex items-start gap-2.5 text-xs text-blue-900">
                            <i class="fa-solid fa-circle-check text-blue-600 mt-0.5 text-sm"></i>
                            <div>
                                <span class="font-extrabold block text-blue-950">Gün Boyu Geçerli Paket</span>
                                <span class="text-blue-800/90 text-[11px] leading-relaxed">Bu kart/bilet seçilen tarih boyunca geçerlidir, belirli bir saat slotu seçmenize gerek yoktur.</span>
                            </div>
                        </div>
                    @else
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5 flex items-center justify-between">
                                <span>3. Saat Slotu Seçimi <span class="text-red-500">*</span></span>
                                <span id="slotLoadingText" class="text-[10px] text-amber-600 font-semibold hidden">
                                    <i class="fa-solid fa-spinner fa-spin mr-1"></i> Slotlar güncelleniyor...
                                </span>
                            </label>
                            <div id="slotsContainer" class="grid grid-cols-3 gap-2">
                                <div class="col-span-3 text-center py-3 text-xs text-slate-400 italic">
                                    Slotlar yükleniyor...
                                </div>
                            </div>
                        </div>
                    @endif

                    <!-- Step 4: Number of Guests (Quantity) -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">
                            {{ ($availabilityType ?? $product->availability_type) === 'time_period' ? '3' : '4' }}. Kişi Sayısı (Katılımcı) <span class="text-red-500">*</span>
                        </label>
                        <div class="flex items-center gap-3">
                            <button type="button" onclick="adjustQty(-1)" class="w-10 h-10 rounded-xl border border-slate-200 bg-slate-50 text-slate-700 font-bold hover:bg-slate-100 transition active:scale-95 flex items-center justify-center">
                                <i class="fa-solid fa-minus text-xs"></i>
                            </button>
                            <input type="number" name="quantity" id="quantityInput" value="{{ old('quantity', 1) }}" min="1" max="50"
                                class="w-20 text-center py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm font-extrabold text-slate-900 focus:outline-none focus:border-amber-500"
                                onchange="calculateTotal()" readonly>
                            <button type="button" onclick="adjustQty(1)" class="w-10 h-10 rounded-xl border border-slate-200 bg-slate-50 text-slate-700 font-bold hover:bg-slate-100 transition active:scale-95 flex items-center justify-center">
                                <i class="fa-solid fa-plus text-xs"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Step 5: Dynamic Variant-Filtered Required Order Data -->
                    @php
                        $reqFields = $requiredOrderData ?? $product->required_order_data ?? [];
                        usort($reqFields, fn ($a, $b) => ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0)));
                    @endphp
                    @if(!empty($reqFields))
                        <div id="requiredFieldsSection" class="pt-3 border-t border-slate-100 space-y-3">
                            <div class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                                <i class="fa-solid fa-list-check text-amber-600"></i>
                                <span>Seçilen Paket İçin Gerekli Ek Bilgiler</span>
                            </div>

                            @foreach($reqFields as $field)
                                @php
                                    $fieldKey = $field['key'] ?? '';
                                    if ($fieldKey === '') continue;
                                    $fieldLabel = $field['label'] ?? ucfirst(str_replace('_', ' ', $fieldKey));
                                    $fieldType = strtolower((string) ($field['type'] ?? 'text'));
                                    $isRequired = !empty($field['required']);
                                    $options = is_array($field['options'] ?? null) ? $field['options'] : [];
                                    $appliesAll = !empty($field['applies_to_all_variants']) || !array_key_exists('applies_to_all_variants', $field);
                                    $variantIds = array_map('intval', is_array($field['variant_ids'] ?? null) ? $field['variant_ids'] : []);
                                    $oldVal = old("required_data.{$fieldKey}", '');
                                @endphp
                                <div class="required-field-wrapper"
                                     data-applies-all="{{ $appliesAll ? '1' : '0' }}"
                                     data-variant-ids="{{ json_encode($variantIds) }}"
                                     data-is-required="{{ $isRequired ? '1' : '0' }}">
                                    <label class="block text-[11px] font-bold text-slate-700 mb-1">
                                        {{ $fieldLabel }} @if($isRequired)<span class="text-red-500">*</span>@endif
                                    </label>

                                    @if($fieldType === 'select' && !empty($options))
                                        <select name="required_data[{{ $fieldKey }}]" autocomplete="off"
                                            class="req-field-input w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:border-amber-500">
                                            <option value="">Seçiniz...</option>
                                            @foreach($options as $opt)
                                                <option value="{{ $opt }}" {{ (string) $oldVal === (string) $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                            @endforeach
                                        </select>
                                    @elseif($fieldType === 'textarea')
                                        <textarea name="required_data[{{ $fieldKey }}]" rows="2" autocomplete="off" placeholder="{{ $fieldLabel }}"
                                            class="req-field-input w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:border-amber-500">{{ $oldVal }}</textarea>
                                    @elseif($fieldType === 'email')
                                        <input type="email" name="required_data[{{ $fieldKey }}]" value="{{ $oldVal }}" autocomplete="off" placeholder="ornek@domain.com"
                                            class="req-field-input w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:border-amber-500">
                                    @elseif($fieldType === 'datetime')
                                        <input type="datetime-local" name="required_data[{{ $fieldKey }}]" value="{{ $oldVal }}" autocomplete="off"
                                            class="req-field-input w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:border-amber-500">
                                    @elseif($fieldType === 'date')
                                        <input type="date" name="required_data[{{ $fieldKey }}]" value="{{ $oldVal }}" autocomplete="off"
                                            class="req-field-input w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:border-amber-500">
                                    @elseif($fieldType === 'time')
                                        <input type="time" name="required_data[{{ $fieldKey }}]" value="{{ $oldVal }}" autocomplete="off"
                                            class="req-field-input w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:border-amber-500">
                                    @elseif($fieldType === 'number')
                                        <input type="number" name="required_data[{{ $fieldKey }}]" value="{{ $oldVal }}" autocomplete="off" placeholder="{{ $fieldLabel }}"
                                            class="req-field-input w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:border-amber-500">
                                    @else
                                        <input type="text" name="required_data[{{ $fieldKey }}]" value="{{ $oldVal }}" autocomplete="off" placeholder="{{ $fieldLabel }}"
                                            class="req-field-input w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:border-amber-500">
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <!-- Step 6: Contact Information (Empty by default — never pre-filled with dealer account name) -->
                    <div class="pt-3 border-t border-slate-100 space-y-3">
                        <div class="text-xs font-bold text-slate-700">Katılımcı / Rezervasyon Sahibi</div>
                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <input type="text" name="customer_first_name" placeholder="Katılımcı Adı *"
                                    value="{{ old('customer_first_name', '') }}" autocomplete="off" minlength="2" required
                                    class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:border-amber-500">
                            </div>
                            <div>
                                <input type="text" name="customer_last_name" placeholder="Katılımcı Soyadı *"
                                    value="{{ old('customer_last_name', '') }}" autocomplete="off" minlength="2" required
                                    class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:border-amber-500">
                            </div>
                        </div>
                        <input type="email" name="customer_email" placeholder="Katılımcı E-posta Adresi *"
                            value="{{ old('customer_email', '') }}" autocomplete="off" required
                            class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:border-amber-500">
                        <div>
                            <input type="tel" name="customer_phone" placeholder="Telefon (Örn: +905321234567) *"
                                value="{{ old('customer_phone', '') }}" autocomplete="off"
                                pattern="^\+?[0-9\s\-\(\)\.]{8,20}$"
                                title="Uluslararası telefon formatında giriniz. Örn: +905321234567" required
                                class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:border-amber-500">
                            <span class="text-[10px] text-slate-400 block mt-1">Uluslararası format (E.164) otomatik doğrulanır. Örn: +905321234567</span>
                        </div>
                    </div>

                    <!-- Total Amount Summary Box -->
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                        <div class="flex items-center justify-between text-xs text-slate-600">
                            <span>Birim Fiyat:</span>
                            <span id="summaryUnitPrice" class="font-bold">€{{ number_format($product->price, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between text-xs text-slate-600">
                            <span>Katılımcı Adedi:</span>
                            <span id="summaryQuantity" class="font-bold">1 Kişi</span>
                        </div>
                        <div class="pt-2 border-t border-slate-200 flex items-center justify-between">
                            <span class="text-sm font-extrabold text-slate-900">Toplam Ödenecek (EUR):</span>
                            <span class="text-xl font-black text-emerald-700" id="summaryTotalAmount">€{{ number_format($product->price, 2) }}</span>
                        </div>
                    </div>

                    <!-- Submit CTA -->
                    <button type="submit" id="submitBtn" class="w-full py-3.5 px-4 bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-700 hover:to-blue-700 text-white font-extrabold text-sm rounded-xl transition duration-200 shadow-md flex items-center justify-center gap-2 active:scale-98">
                        <i class="fa-solid fa-lock text-xs"></i>
                        <span>Kredi Kartı ile Satın Al (Stripe)</span>
                        <i class="fa-solid fa-arrow-right text-xs"></i>
                    </button>

                    <!-- Trust badges -->
                    <div class="text-center pt-2">
                        <div class="flex items-center justify-center gap-3 text-slate-400 text-lg mb-1">
                            <i class="fa-brands fa-cc-visa"></i>
                            <i class="fa-brands fa-cc-mastercard"></i>
                            <i class="fa-brands fa-stripe"></i>
                        </div>
                        <p class="text-[10px] text-slate-400">
                            Ödeme önce provizyon olarak alınır; IWC rezervasyonu onaylanmazsa tahsilat yapılmadan iptal edilir.
                        </p>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const isTimePeriod = "{{ ($availabilityType ?? $product->availability_type) === 'time_period' ? '1' : '0' }}" === '1';
    let currentUnitPrice = {{ (float) $product->price }};

    function getSelectedVariantId() {
        const checkedRadio = document.querySelector('.variant-radio:checked');
        if (checkedRadio) {
            return parseInt(checkedRadio.value, 10);
        }
        const singleInput = document.getElementById('singleVariantInput');
        return singleInput ? parseInt(singleInput.value, 10) : null;
    }

    function updateRequiredFieldsForVariant() {
        const selectedVariantId = getSelectedVariantId();
        const section = document.getElementById('requiredFieldsSection');
        if (!section) return;

        const wrappers = section.querySelectorAll('.required-field-wrapper');
        let visibleCount = 0;

        wrappers.forEach(wrapper => {
            const appliesAll = wrapper.getAttribute('data-applies-all') === '1';
            let variantIds = [];
            try {
                variantIds = JSON.parse(wrapper.getAttribute('data-variant-ids') || '[]');
            } catch (e) {
                variantIds = [];
            }
            const isReq = wrapper.getAttribute('data-is-required') === '1';

            const allowed = appliesAll || (selectedVariantId !== null && variantIds.includes(selectedVariantId));
            const inputs = wrapper.querySelectorAll('.req-field-input');

            if (allowed) {
                wrapper.classList.remove('hidden');
                visibleCount++;
                inputs.forEach(inp => {
                    inp.disabled = false;
                    if (isReq) {
                        inp.setAttribute('required', 'required');
                    } else {
                        inp.removeAttribute('required');
                    }
                });
            } else {
                wrapper.classList.add('hidden');
                inputs.forEach(inp => {
                    inp.disabled = true;
                    inp.removeAttribute('required');
                });
            }
        });

        if (visibleCount === 0) {
            section.classList.add('hidden');
        } else {
            section.classList.remove('hidden');
        }
    }

    function onVariantChanged() {
        calculateTotal();
        updateRequiredFieldsForVariant();
    }

    function adjustQty(amount) {
        const input = document.getElementById('quantityInput');
        let current = parseInt(input.value) || 1;
        current += amount;
        if (current < 1) current = 1;
        if (current > 50) current = 50;
        input.value = current;
        calculateTotal();
    }

    function calculateTotal() {
        const checkedRadio = document.querySelector('.variant-radio:checked');
        if (checkedRadio) {
            currentUnitPrice = parseFloat(checkedRadio.getAttribute('data-price')) || currentUnitPrice;
        }

        const qty = parseInt(document.getElementById('quantityInput').value) || 1;
        const total = (currentUnitPrice * qty).toFixed(2);

        document.getElementById('displayUnitPrice').innerText = '€' + currentUnitPrice.toFixed(2);
        document.getElementById('summaryUnitPrice').innerText = '€' + currentUnitPrice.toFixed(2);
        document.getElementById('summaryQuantity').innerText = qty + ' Kişi';
        document.getElementById('summaryTotalAmount').innerText = '€' + total;
    }

    function selectSlot(btn, time) {
        document.getElementById('selectedServiceTime').value = time;
        document.querySelectorAll('.slot-btn').forEach(b => {
            if (!b.disabled) {
                b.className = 'slot-btn px-2.5 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-700 font-bold text-xs text-center hover:border-amber-400 transition';
            }
        });
        btn.className = 'slot-btn px-2.5 py-2 rounded-xl border border-amber-500 bg-amber-50 text-amber-800 font-bold text-xs text-center transition';
    }

    function onDateChanged(date) {
        if (!isTimePeriod) {
            fetchSlotsForDate(date);
        }
    }

    function fetchSlotsForDate(date) {
        const loading = document.getElementById('slotLoadingText');
        const container = document.getElementById('slotsContainer');
        if (!container) return;

        if (loading) loading.classList.remove('hidden');

        fetch(`{{ route('customer.iwc.availability', $product->id) }}?date=${encodeURIComponent(date)}`)
            .then(res => res.json())
            .then(data => {
                if (loading) loading.classList.add('hidden');
                if (data.status && data.slots && data.slots.length > 0) {
                    container.innerHTML = '';
                    let firstSelected = false;

                    data.slots.forEach(slot => {
                        const time = slot.start_time;
                        const isFull = slot.status === 'full' || slot.available === 0;

                        if (!firstSelected && !isFull) {
                            document.getElementById('selectedServiceTime').value = time;
                            firstSelected = true;
                        }

                        const disabledAttr = isFull ? 'disabled' : '';
                        const isCurrent = document.getElementById('selectedServiceTime').value === time;

                        const btnClass = isFull
                            ? 'slot-btn opacity-40 cursor-not-allowed px-2.5 py-2 rounded-xl border border-slate-200 bg-slate-100 text-slate-400 font-semibold text-xs text-center'
                            : (isCurrent
                                ? 'slot-btn px-2.5 py-2 rounded-xl border border-amber-500 bg-amber-50 text-amber-800 font-bold text-xs text-center transition'
                                : 'slot-btn px-2.5 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-700 font-bold text-xs text-center hover:border-amber-400 transition');

                        container.innerHTML += `
                            <button type="button" class="${btnClass}" ${disabledAttr} onclick="selectSlot(this, '${time}')">
                                ${time} ${isFull ? '<span class="text-[9px] block text-red-500">Dolu</span>' : ''}
                            </button>
                        `;
                    });

                    if (!firstSelected) {
                        document.getElementById('selectedServiceTime').value = '';
                        container.innerHTML = '<div class="col-span-3 text-center py-2 text-xs text-red-500 font-semibold">Bu tarihte uygun saat slotu bulunmamaktadır.</div>';
                    }
                } else {
                    document.getElementById('selectedServiceTime').value = '';
                    const msg = data.message || 'Bu tarihte uygun saat slotu bulunamadı.';
                    container.innerHTML = `<div class="col-span-3 text-center py-2 text-xs text-red-500 font-semibold">${msg}</div>`;
                }
            })
            .catch(() => {
                if (loading) loading.classList.add('hidden');
                container.innerHTML = '<div class="col-span-3 text-center py-2 text-xs text-slate-400">Slotlar yüklenemedi.</div>';
            });
    }

    document.addEventListener('DOMContentLoaded', function() {
        onVariantChanged();
        if (!isTimePeriod) {
            const dateInput = document.getElementById('serviceDateInput');
            if (dateInput && dateInput.value) {
                fetchSlotsForDate(dateInput.value);
            }
        }
    });
</script>
@endpush
