@extends('layouts.app')

@section('title', 'IWC Sipariş Yönetimi — Admin')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2.5">
                <i class="fa-solid fa-ticket-simple text-amber-500"></i>
                <span>IWC Tur Sipariş Yönetimi</span>
            </h1>
            <p class="text-slate-500 text-sm mt-1">
                Takılı kalan ödenmiş siparişlerin ek alanlarını ve tarihini düzenleyin, IWC'ye yeniden iletin veya Stripe iadesi (refund) yapın.
            </p>
        </div>

        @if($stuckCount > 0)
            <a href="{{ route('admin.iwc-orders.index', ['filter' => 'stuck']) }}"
               class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-extrabold text-xs shadow-sm inline-flex items-center gap-2 transition">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>Takılı Kalan Siparişler ({{ $stuckCount }})</span>
            </a>
        @endif
    </div>

    <!-- Search & Filter Bar -->
    <div class="glass-card p-4 rounded-2xl bg-white border border-slate-200 shadow-sm flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
        <form method="GET" action="{{ route('admin.iwc-orders.index') }}" class="flex items-center gap-2 w-full lg:w-96" data-no-loader>
            <div class="relative flex-1">
                <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                <input type="text" name="search" value="{{ $search }}" placeholder="Sipariş no (WVPYQE), tur, müşteri..."
                    class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:border-amber-500 focus:bg-white">
            </div>
            @if($filter !== 'all')
                <input type="hidden" name="filter" value="{{ $filter }}">
            @endif
            <button type="submit" class="px-3.5 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold rounded-xl transition">Ara</button>
        </form>

        <div class="flex flex-wrap items-center gap-1.5">
            @php
                $filters = [
                    'all' => ['label' => 'Tümü', 'cls' => 'bg-slate-800 text-white'],
                    'stuck' => ['label' => "Takılı ({$stuckCount})", 'cls' => 'bg-rose-600 text-white'],
                    'paid' => ['label' => 'Ödendi', 'cls' => 'bg-emerald-600 text-white'],
                    'pending' => ['label' => 'Ödeme Bekliyor', 'cls' => 'bg-amber-600 text-white'],
                    'voided' => ['label' => 'Provizyon İptal', 'cls' => 'bg-indigo-600 text-white'],
                    'refunded' => ['label' => 'İade Edildi', 'cls' => 'bg-purple-600 text-white'],
                    'expired' => ['label' => 'Süresi Doldu', 'cls' => 'bg-slate-600 text-white'],
                ];
            @endphp
            @foreach($filters as $key => $meta)
                <a href="{{ route('admin.iwc-orders.index', ['filter' => $key, 'search' => $search]) }}"
                   class="px-3 py-1.5 rounded-xl text-[11px] font-bold transition {{ $filter === $key ? $meta['cls'] : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    {{ $meta['label'] }}
                </a>
            @endforeach
        </div>
    </div>

    <!-- Orders List -->
    <div class="space-y-3">
        @forelse($orders as $order)
            @php
                $allErrors = $order->getAllIwcErrors();
                $allowedFields = $order->product
                    ? $order->product->getAllowedFieldsForVariant($order->product_variant_id ? (int) $order->product_variant_id : null)
                    : [];
                $existingMap = [];
                foreach (($order->required_data ?? []) as $item) {
                    if (is_array($item) && isset($item['key'])) {
                        $existingMap[$item['key']] = $item['value'] ?? '';
                    }
                }
                $isStuck = ($order->isPaid() || $order->isAuthorized()) && empty($order->iwc_order_id);
            @endphp

            <div class="glass-panel rounded-2xl bg-white border {{ $isStuck ? 'border-rose-300 ring-1 ring-rose-100' : 'border-slate-200' }} p-4 md:p-5 space-y-3">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <!-- Left Summary -->
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono font-black text-sm text-slate-900">{{ $order->order_no }}</span>
                            <span class="text-[11px] text-slate-400">{{ $order->created_at->format('d.m.Y H:i') }}</span>
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-700">
                                Bayi: {{ $order->user->name ?? ('#' . $order->user_id) }}
                            </span>
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-extrabold bg-amber-50 text-amber-800 border border-amber-200">
                                {{ $order->service_date }}
                            </span>
                        </div>
                        <div class="text-xs text-slate-700">
                            <strong class="text-slate-900">{{ $order->product_name }}</strong>
                            @if($order->variant_label)
                                <span class="text-slate-500">({{ $order->variant_label }} — Variant #{{ $order->product_variant_id }})</span>
                            @endif
                            • <strong>{{ $order->quantity }} Kişi</strong>
                            • <span class="font-black text-emerald-700">€{{ number_format($order->total_amount, 2) }}</span>
                        </div>
                        <div class="text-[11px] text-slate-500">
                            Katılımcı: <strong class="text-slate-700">{{ $order->customer_first_name }} {{ $order->customer_last_name }}</strong>
                            • {{ $order->customer_email }}
                            • <span class="font-mono">{{ $order->customer_phone }}</span>
                            @if($order->stripe_payment_intent_id)
                                • <span class="font-mono text-indigo-600">{{ $order->stripe_payment_intent_id }}</span>
                            @endif
                        </div>
                    </div>

                    <!-- Right Status Badges & Actions -->
                    <div class="flex flex-wrap items-center gap-2">
                        @if($order->isPaid())
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Ödendi</span>
                        @elseif($order->isAuthorized())
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200">Provizyonda</span>
                        @elseif($order->isVoided())
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">Provizyon İptal (Tahsil Edilmedi)</span>
                        @elseif($order->isRefunded())
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-purple-50 text-purple-700 border border-purple-200">İade Edildi ({{ $order->refund_id }})</span>
                        @elseif($order->isExpired())
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 border border-slate-200">Süresi Doldu</span>
                        @elseif($order->isPendingPayment())
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Ödeme Bekliyor</span>
                        @else
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200">{{ ucfirst($order->payment_status) }}</span>
                        @endif

                        @if($order->iwc_order_id)
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold {{ $order->isIwcConfirmed() ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : 'bg-blue-50 text-blue-700 border-blue-200' }} border">
                                IWC #{{ $order->iwc_order_id }} ({{ $order->iwc_order_status ?? 'pending' }})
                            </span>
                            <form action="{{ route('admin.iwc-orders.sync-status', $order->id) }}" method="POST" class="inline" data-no-loader>
                                @csrf
                                <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold border border-slate-200">
                                    <i class="fa-solid fa-arrows-rotate mr-1"></i>Durum Çek
                                </button>
                            </form>
                        @elseif($isStuck)
                            <button type="button" onclick="toggleEditPanel({{ $order->id }})"
                                class="px-3 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 text-[11px] font-bold border border-amber-300">
                                <i class="fa-solid fa-pen-to-square mr-1"></i>Düzenle
                            </button>

                            <form action="{{ route('admin.iwc-orders.retry-iwc', $order->id) }}" method="POST" class="inline" data-no-loader>
                                @csrf
                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] font-bold shadow-sm">
                                    <i class="fa-solid fa-rotate-right mr-1"></i>IWC'ye Yeniden İlet
                                </button>
                            </form>

                            <form action="{{ route('admin.iwc-orders.refund', $order->id) }}" method="POST" class="inline"
                                  onsubmit="return confirm('{{ $order->order_no }} siparişi için €{{ number_format($order->total_amount, 2) }} Stripe iadesi yapılsın mı?');" data-no-loader>
                                @csrf
                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold border border-rose-300">
                                    <i class="fa-solid fa-rotate-left mr-1"></i>İade Et (Refund)
                                </button>
                            </form>
                        @endif
                    </div>
                </div>

                <!-- Full IWC Error Details (NEVER truncated) -->
                @if(!empty($allErrors))
                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 text-xs space-y-1">
                        <div class="font-extrabold text-[11px] text-rose-700 flex items-center gap-1.5">
                            <i class="fa-solid fa-bug"></i>
                            <span>IWC Hata Detayları ({{ count($allErrors) }} kayıt):</span>
                        </div>
                        <ul class="list-disc pl-5 space-y-0.5 font-mono text-[11px]">
                            @foreach($allErrors as $errLine)
                                <li>{{ $errLine }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <!-- Collapsible Edit Form for Stuck Orders -->
                @if($isStuck)
                    <div id="editPanel-{{ $order->id }}" class="hidden pt-3 border-t border-slate-200">
                        <form action="{{ route('admin.iwc-orders.update', $order->id) }}" method="POST" class="space-y-3 bg-slate-50 p-4 rounded-xl border border-slate-200" data-no-loader>
                            @csrf
                            @method('PUT')
                            <div class="text-xs font-extrabold text-slate-800">
                                Sipariş Bilgilerini & Variant #{{ $order->product_variant_id }} İzinli Alanlarını Düzenle
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Etkinlik Tarihi & Saati (YYYY-MM-DD HH:mm)</label>
                                    <input type="text" name="service_date" value="{{ $order->service_date }}" required
                                        class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs font-mono">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Ad</label>
                                    <input type="text" name="customer_first_name" value="{{ $order->customer_first_name }}" required
                                        class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Soyad</label>
                                    <input type="text" name="customer_last_name" value="{{ $order->customer_last_name }}" required
                                        class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 mb-1">E-posta</label>
                                    <input type="email" name="customer_email" value="{{ $order->customer_email }}" required
                                        class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Telefon (E.164)</label>
                                    <input type="text" name="customer_phone" value="{{ $order->customer_phone }}" required
                                        class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs font-mono">
                                </div>
                            </div>

                            @if(!empty($allowedFields))
                                <div class="pt-2 border-t border-slate-200">
                                    <div class="text-[11px] font-bold text-amber-800 mb-2">
                                        Bu Variant İçin İzin Verilen Ek Alanlar (Diğer alanlar otomatik filtrelenecektir):
                                    </div>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        @foreach($allowedFields as $field)
                                            @php
                                                $fKey = $field['key'];
                                                $fLabel = $field['label'] ?? $fKey;
                                                $fType = strtolower((string) ($field['type'] ?? 'text'));
                                                $fReq = !empty($field['required']);
                                                $fVal = $existingMap[$fKey] ?? '';
                                                $fOpts = is_array($field['options'] ?? null) ? $field['options'] : [];
                                            @endphp
                                            <div>
                                                <label class="block text-[10px] font-bold text-slate-600 mb-1">
                                                    {{ $fLabel }} <span class="font-mono text-slate-400">({{ $fKey }})</span>
                                                    @if($fReq)<span class="text-rose-500">*</span>@endif
                                                </label>
                                                @if($fType === 'select' && !empty($fOpts))
                                                    <select name="required_data[{{ $fKey }}]" {{ $fReq ? 'required' : '' }}
                                                        class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs">
                                                        <option value="">Seçiniz...</option>
                                                        @foreach($fOpts as $opt)
                                                            <option value="{{ $opt }}" {{ $fVal === (string) $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                                        @endforeach
                                                    </select>
                                                @else
                                                    <input type="text" name="required_data[{{ $fKey }}]" value="{{ $fVal }}" {{ $fReq ? 'required' : '' }}
                                                        class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-xs">
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            <div class="flex items-center justify-end gap-2 pt-2">
                                <button type="button" onclick="toggleEditPanel({{ $order->id }})" class="px-3 py-1.5 rounded-lg bg-slate-200 text-slate-700 text-xs font-bold">Vazgeç</button>
                                <button type="submit" class="px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">Değişiklikleri Kaydet</button>
                            </div>
                        </form>
                    </div>
                @endif
            </div>
        @empty
            <div class="glass-card rounded-2xl p-12 text-center bg-white border border-slate-200 text-slate-400 text-sm">
                Seçilen filtreye uygun IWC siparişi bulunamadı.
            </div>
        @endforelse
    </div>

    <div>
        {{ $orders->links() }}
    </div>
</div>
@endsection

@push('scripts')
<script>
    function toggleEditPanel(id) {
        const el = document.getElementById('editPanel-' + id);
        if (el) el.classList.toggle('hidden');
    }
</script>
@endpush
