@extends('layouts.app')

@section('title', 'Satın Alınan Turlar — Istanbul Welcome Card')

@section('content')
<div class="space-y-6">
    <!-- Top Header -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2.5">
                <i class="fa-solid fa-ticket text-amber-500"></i>
                <span>Satın Alınan Turlar & Rezervasyonlar</span>
            </h1>
            <p class="text-slate-500 text-sm mt-1">
                Kredi kartı ile satın aldığınız IWC turlarını, onay durumlarını ve biletlerinizi bu ekrandan takip edebilirsiniz.
            </p>
        </div>

        <div class="flex items-center gap-2">
            @if(Auth::user()->isAdmin())
                <a href="{{ route('admin.iwc-orders.index') }}" class="px-3.5 py-2.5 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-xl transition flex items-center gap-1.5 shadow-sm">
                    <i class="fa-solid fa-wrench text-[11px]"></i>
                    <span>Admin Sipariş Yönetimi</span>
                </a>
            @endif
            <a href="{{ route('customer.iwc.index') }}" class="px-4 py-2.5 bg-amber-500 hover:bg-amber-600 text-white font-extrabold text-xs rounded-xl transition flex items-center gap-2 shadow-sm active:scale-95">
                <i class="fa-solid fa-plus text-xs"></i>
                <span>Yeni Tur Satın Al</span>
            </a>
        </div>
    </div>

    <!-- Search & Filter Toolbar -->
    <div class="glass-card p-4 rounded-2xl bg-white border border-slate-200 shadow-sm flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
        <form method="GET" action="{{ route('customer.iwc.orders') }}" class="flex items-center gap-2 w-full lg:w-96" data-no-loader>
            <div class="relative flex-1">
                <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                <input type="text" name="search" value="{{ $search }}" placeholder="Sipariş no, tur adı veya katılımcı ara..."
                    class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium text-slate-900 focus:outline-none focus:border-amber-500 focus:bg-white transition">
            </div>
            @if($status)
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            <button type="submit" class="px-3.5 py-2 bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold rounded-xl transition">Ara</button>
        </form>

        <div class="flex items-center gap-1.5 flex-wrap">
            <a href="{{ route('customer.iwc.orders') }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ empty($status) ? 'bg-amber-500 text-white shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                Tümü ({{ $orders->total() }})
            </a>
            <a href="{{ route('customer.iwc.orders', ['status' => 'paid']) }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $status === 'paid' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200' }}">
                <i class="fa-solid fa-check mr-1"></i> Ödendi
            </a>
            <a href="{{ route('customer.iwc.orders', ['status' => 'pending']) }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $status === 'pending' ? 'bg-amber-600 text-white shadow-sm' : 'bg-amber-50 text-amber-700 hover:bg-amber-100 border border-amber-200' }}">
                <i class="fa-solid fa-clock mr-1"></i> Ödeme Bekliyor
            </a>
            <a href="{{ route('customer.iwc.orders', ['status' => 'voided']) }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $status === 'voided' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200' }}">
                Provizyon İptal
            </a>
            <a href="{{ route('customer.iwc.orders', ['status' => 'expired']) }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $status === 'expired' ? 'bg-slate-700 text-white shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                Süresi Doldu
            </a>
        </div>
    </div>

    <!-- Desktop Compact Table (5 columns — fits cleanly without horizontal overflow at 1280px+) -->
    <div class="hidden md:block glass-panel rounded-2xl bg-white border border-slate-200 overflow-hidden shadow-sm">
        <table class="w-full text-left border-collapse text-xs table-fixed">
            <thead>
                <tr class="bg-slate-50/80 border-b border-slate-200 text-slate-500 uppercase tracking-wider font-extrabold text-[10px]">
                    <th class="p-3.5 w-[21%]">Sipariş & Etkinlik Tarihi</th>
                    <th class="p-3.5 w-[26%]">Tur & Katılımcı</th>
                    <th class="p-3.5 w-[16%]">Tutar & Ödeme</th>
                    <th class="p-3.5 w-[19%]">IWC Durumu</th>
                    <th class="p-3.5 w-[18%] text-right">İşlem</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                @forelse($orders as $order)
                    @php
                        $allErrors = $order->getAllIwcErrors();
                        $voucherPayload = [
                            'order_no' => $order->order_no,
                            'product_name' => $order->product_name,
                            'variant_label' => $order->variant_label,
                            'service_date' => $order->service_date,
                            'quantity' => $order->quantity,
                            'customer_first_name' => $order->customer_first_name,
                            'customer_last_name' => $order->customer_last_name,
                            'iwc_order_id' => $order->iwc_order_id,
                            'iwc_order_status' => $order->iwc_order_status,
                            'hotel_name' => $order->hotel_name,
                            'is_voucher_ready' => $order->isVoucherReady(),
                        ];
                    @endphp
                    <tr class="hover:bg-slate-50/80 transition align-top">
                        <!-- Col 1: Order No + Service Date -->
                        <td class="p-3.5">
                            <div class="flex items-center gap-1.5 font-mono font-bold text-slate-900 text-[11px]">
                                <span class="w-2 h-2 rounded-full shrink-0 {{ $order->isPaid() ? 'bg-emerald-500' : ($order->isPendingPayment() ? 'bg-amber-500' : 'bg-slate-400') }}"></span>
                                <span class="truncate">{{ $order->order_no }}</span>
                            </div>
                            <div class="text-[10px] text-slate-400 mt-0.5">{{ $order->created_at->format('d.m.Y H:i') }}</div>
                            <div class="mt-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-50 border border-amber-200 text-amber-800 font-bold text-[10px]">
                                <i class="fa-solid fa-calendar-day text-[9px]"></i>
                                <span>{{ $order->service_date }}</span>
                            </div>
                        </td>

                        <!-- Col 2: Tour + Customer -->
                        <td class="p-3.5">
                            <div class="font-extrabold text-slate-900 leading-snug break-words">{{ $order->product_name }}</div>
                            @if($order->variant_label)
                                <div class="text-[10px] text-amber-700 font-semibold mt-0.5">
                                    <i class="fa-solid fa-tag text-[9px] mr-1"></i>{{ $order->variant_label }}
                                </div>
                            @endif
                            <div class="text-[11px] text-slate-600 mt-1.5 font-semibold">
                                {{ $order->customer_first_name }} {{ $order->customer_last_name }}
                                <span class="text-slate-400 font-normal">({{ $order->quantity }} Kişi)</span>
                            </div>
                            <div class="text-[10px] text-slate-400 font-mono truncate">{{ $order->customer_phone }}</div>
                        </td>

                        <!-- Col 3: Amount & Payment -->
                        <td class="p-3.5">
                            <div class="font-black text-slate-900 text-sm">€{{ number_format($order->total_amount, 2) }}</div>
                            <div class="mt-1">
                                @if($order->isPaid())
                                    <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded inline-flex items-center gap-1">
                                        <i class="fa-brands fa-stripe text-indigo-600"></i> Ödendi
                                    </span>
                                @elseif($order->isAuthorized())
                                    <span class="text-[10px] font-bold text-blue-700 bg-blue-50 border border-blue-200 px-2 py-0.5 rounded inline-flex items-center gap-1">
                                        Provizyonda
                                    </span>
                                @elseif($order->isVoided())
                                    <span class="text-[10px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-2 py-0.5 rounded inline-flex items-center gap-1">
                                        Provizyon İptal
                                    </span>
                                @elseif($order->isRefunded())
                                    <span class="text-[10px] font-bold text-purple-700 bg-purple-50 border border-purple-200 px-2 py-0.5 rounded inline-flex items-center gap-1">
                                        İade Edildi
                                    </span>
                                @elseif($order->isExpired())
                                    <span class="text-[10px] font-bold text-slate-600 bg-slate-100 border border-slate-200 px-2 py-0.5 rounded inline-flex items-center gap-1">
                                        Süresi Doldu
                                    </span>
                                @elseif($order->isPendingPayment())
                                    <span class="text-[10px] font-bold text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded inline-flex items-center gap-1">
                                        <i class="fa-solid fa-clock"></i> Ödeme Bekliyor
                                    </span>
                                @else
                                    <span class="text-[10px] font-bold text-rose-700 bg-rose-50 border border-rose-200 px-2 py-0.5 rounded inline-flex items-center gap-1">
                                        İptal / Başarısız
                                    </span>
                                @endif
                            </div>
                        </td>

                        <!-- Col 4: IWC Status (Accurate for unpaid, voided, pending_review, confirmed) -->
                        <td class="p-3.5">
                            @if($order->isPendingPayment())
                                <span class="px-2 py-1 rounded-lg text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200 inline-flex items-center gap-1">
                                    <i class="fa-solid fa-hourglass-half"></i>
                                    <span>Ödeme bekleniyor</span>
                                </span>
                                <span class="block text-[10px] text-slate-400 mt-0.5">IWC'ye iletilmedi</span>
                            @elseif($order->isExpired() || $order->payment_status === 'failed')
                                <span class="px-2 py-1 rounded-lg text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200 inline-flex items-center gap-1">
                                    <i class="fa-solid fa-ban"></i>
                                    <span>İptal / IWC'ye İletilmedi</span>
                                </span>
                            @elseif($order->isVoided())
                                <span class="px-2 py-1 rounded-lg text-[10px] font-bold bg-indigo-50 text-indigo-800 border border-indigo-200 inline-flex items-center gap-1">
                                    <i class="fa-solid fa-shield-halved"></i>
                                    <span>IWC Reddetti (Ücret Alınmadı)</span>
                                </span>
                            @elseif($order->isRefunded())
                                <span class="px-2 py-1 rounded-lg text-[10px] font-bold bg-purple-50 text-purple-800 border border-purple-200 inline-flex items-center gap-1">
                                    <i class="fa-solid fa-rotate-left"></i>
                                    <span>İade Edildi</span>
                                </span>
                            @elseif($order->isIwcConfirmed())
                                <span class="px-2 py-1 rounded-lg text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 inline-flex items-center gap-1">
                                    <i class="fa-solid fa-circle-check"></i>
                                    <span>IWC #{{ $order->iwc_order_id }} (Onaylı)</span>
                                </span>
                            @elseif($order->iwc_order_id)
                                <span class="px-2 py-1 rounded-lg text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200 inline-flex items-center gap-1">
                                    <i class="fa-solid fa-clock"></i>
                                    <span>IWC #{{ $order->iwc_order_id }} ({{ ucfirst($order->iwc_order_status ?? 'Onay Bekliyor') }})</span>
                                </span>
                            @else
                                <span class="px-2 py-1 rounded-lg text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 inline-flex items-center gap-1">
                                    <i class="fa-solid fa-triangle-exclamation"></i>
                                    <span>IWC İletim Hatası</span>
                                </span>
                            @endif
                        </td>

                        <!-- Col 5: Actions -->
                        <td class="p-3.5 text-right">
                            <div class="flex flex-col items-end gap-1.5">
                                @if($order->isVoucherReady())
                                    <button type="button" onclick='openVoucherModal(@json($voucherPayload))'
                                        class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] rounded-lg transition inline-flex items-center gap-1.5 shadow-sm">
                                        <i class="fa-solid fa-qrcode"></i>
                                        <span>Voucher / QR</span>
                                    </button>
                                @elseif($order->isPaid() && $order->iwc_order_id)
                                    <form action="{{ route('customer.iwc.orders.refresh-status', $order->id) }}" method="POST" class="inline" data-no-loader>
                                        @csrf
                                        <button type="submit"
                                            class="px-2.5 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 font-bold text-[11px] rounded-lg border border-blue-200 inline-flex items-center gap-1 transition">
                                            <i class="fa-solid fa-arrows-rotate text-[10px]"></i>
                                            <span>Durumu Sorgula</span>
                                        </button>
                                    </form>
                                    <span class="text-[10px] text-slate-400">Onay bekleniyor (QR kilitli)</span>
                                @elseif($order->isPaid() && empty($order->iwc_order_id))
                                    <form action="{{ route('customer.iwc.orders.retry-iwc', $order->id) }}" method="POST" class="inline" data-no-loader>
                                        @csrf
                                        <button type="submit"
                                            class="px-2.5 py-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold text-[11px] rounded-lg transition border border-indigo-200 inline-flex items-center gap-1">
                                            <i class="fa-solid fa-rotate-right text-[10px]"></i>
                                            <span>IWC'ye Gönder</span>
                                        </button>
                                    </form>
                                @else
                                    <span class="text-[10px] text-slate-400">—</span>
                                @endif
                            </div>
                        </td>
                    </tr>

                    <!-- Full Error Detail Sub-Row (Never clipped or truncated) -->
                    @if(!empty($allErrors) && empty($order->iwc_order_id) && !$order->isPendingPayment())
                        <tr class="bg-rose-50/60">
                            <td colspan="5" class="px-4 py-2.5 text-[11px] text-rose-800 border-t border-rose-100">
                                <div class="flex items-start gap-2">
                                    <i class="fa-solid fa-circle-exclamation text-rose-600 mt-0.5 shrink-0"></i>
                                    <div class="space-y-0.5 break-words">
                                        <span class="font-bold">Sağlayıcı Yanıtı ({{ count($allErrors) }}):</span>
                                        @foreach($allErrors as $errLine)
                                            <div class="font-mono text-[10px] text-rose-900">• {{ $errLine }}</div>
                                        @endforeach
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="5" class="p-12 text-center text-slate-400">
                            <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto text-xl mb-3 border border-slate-200">
                                <i class="fa-solid fa-ticket"></i>
                            </div>
                            <h4 class="font-bold text-slate-700 text-sm">Henüz Satın Alınmış Tur Bulunmuyor</h4>
                            <p class="text-xs text-slate-400 mt-1">Kredi kartı ile satın aldığınız turlar burada listelenecektir.</p>
                            <div class="mt-4">
                                <a href="{{ route('customer.iwc.index') }}" class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white font-bold text-xs rounded-xl transition inline-block">
                                    Turları İncele
                                </a>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="p-4 border-t border-slate-200">
            {{ $orders->links() }}
        </div>
    </div>

    <!-- Mobile Card Layout (< 768px) -->
    <div class="md:hidden space-y-3">
        @forelse($orders as $order)
            @php
                $allErrors = $order->getAllIwcErrors();
                $voucherPayload = [
                    'order_no' => $order->order_no,
                    'product_name' => $order->product_name,
                    'variant_label' => $order->variant_label,
                    'service_date' => $order->service_date,
                    'quantity' => $order->quantity,
                    'customer_first_name' => $order->customer_first_name,
                    'customer_last_name' => $order->customer_last_name,
                    'iwc_order_id' => $order->iwc_order_id,
                    'iwc_order_status' => $order->iwc_order_status,
                    'hotel_name' => $order->hotel_name,
                    'is_voucher_ready' => $order->isVoucherReady(),
                ];
            @endphp
            <div class="glass-card rounded-2xl bg-white border border-slate-200 p-4 space-y-3">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <div class="font-mono font-bold text-xs text-slate-900">{{ $order->order_no }}</div>
                        <div class="text-[10px] text-slate-400">{{ $order->created_at->format('d.m.Y H:i') }}</div>
                    </div>
                    <div class="text-right">
                        <div class="font-black text-sm text-slate-900">€{{ number_format($order->total_amount, 2) }}</div>
                        <span class="text-[10px] font-bold text-amber-700">{{ $order->service_date }}</span>
                    </div>
                </div>

                <div>
                    <div class="font-extrabold text-sm text-slate-900">{{ $order->product_name }}</div>
                    @if($order->variant_label)
                        <div class="text-[11px] text-amber-700 font-semibold">{{ $order->variant_label }}</div>
                    @endif
                    <div class="text-xs text-slate-600 mt-1">
                        {{ $order->customer_first_name }} {{ $order->customer_last_name }} ({{ $order->quantity }} Kişi) • {{ $order->customer_phone }}
                    </div>
                </div>

                @if(!empty($allErrors) && empty($order->iwc_order_id) && !$order->isPendingPayment())
                    <div class="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-[11px] text-rose-900 font-mono space-y-0.5">
                        @foreach($allErrors as $errLine)
                            <div>• {{ $errLine }}</div>
                        @endforeach
                    </div>
                @endif

                <div class="flex items-center justify-between pt-2 border-t border-slate-100">
                    <span class="text-[11px] font-bold text-slate-600">
                        @if($order->isPendingPayment())
                            Ödeme bekleniyor
                        @elseif($order->isVoided())
                            Provizyon iptal (Ücret alınmadı)
                        @elseif($order->isExpired())
                            Süresi doldu
                        @elseif($order->isRefunded())
                            İade edildi
                        @elseif($order->isIwcConfirmed())
                            IWC #{{ $order->iwc_order_id }} (Onaylı)
                        @elseif($order->iwc_order_id)
                            IWC #{{ $order->iwc_order_id }} (Onay bekliyor)
                        @else
                            IWC iletim hatası
                        @endif
                    </span>

                    <div>
                        @if($order->isVoucherReady())
                            <button type="button" onclick='openVoucherModal(@json($voucherPayload))'
                                class="px-3 py-1.5 bg-emerald-600 text-white font-bold text-xs rounded-lg">
                                Voucher / QR
                            </button>
                        @elseif($order->isPaid() && $order->iwc_order_id)
                            <form action="{{ route('customer.iwc.orders.refresh-status', $order->id) }}" method="POST" class="inline" data-no-loader>
                                @csrf
                                <button type="submit" class="px-2.5 py-1.5 bg-blue-50 text-blue-700 font-bold text-xs rounded-lg border border-blue-200">
                                    Durumu Sorgula
                                </button>
                            </form>
                        @elseif($order->isPaid() && empty($order->iwc_order_id))
                            <form action="{{ route('customer.iwc.orders.retry-iwc', $order->id) }}" method="POST" class="inline" data-no-loader>
                                @csrf
                                <button type="submit" class="px-2.5 py-1.5 bg-indigo-600 text-white font-bold text-xs rounded-lg">
                                    IWC'ye Gönder
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-8 text-center text-slate-400 text-xs bg-white rounded-2xl border border-slate-200">
                Henüz satın alınmış tur bulunmuyor.
            </div>
        @endforelse

        <div>
            {{ $orders->links() }}
        </div>
    </div>
</div>

<!-- Voucher Details Modal (ONLY opens for confirmed IWC orders) -->
<div id="voucherModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm hidden">
    <div class="glass-card rounded-2xl max-w-lg w-full bg-white border border-slate-200 shadow-2xl overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-emerald-600 to-teal-600 text-white">
            <div class="flex items-center gap-2.5">
                <i class="fa-solid fa-ticket text-xl"></i>
                <div>
                    <h3 class="font-black text-sm tracking-wide">ONAYLI REZERVASYON VOUCHER</h3>
                    <span class="text-[10px] text-emerald-100 uppercase tracking-widest block font-mono" id="modalOrderNo">IWC-XXXXXX</span>
                </div>
            </div>
            <button onclick="closeVoucherModal()" class="w-8 h-8 rounded-xl bg-white/20 hover:bg-white/30 text-white flex items-center justify-center transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="p-6 space-y-4">
            <div class="text-center p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Tur / Deneyim Adı</div>
                <h4 class="text-base font-extrabold text-slate-900" id="modalTourName">Tur Adı</h4>
                <div class="text-xs font-semibold text-amber-700" id="modalVariant">Standart Katılım</div>
            </div>

            <div class="grid grid-cols-2 gap-3 text-xs">
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100 space-y-0.5">
                    <span class="text-[10px] text-slate-400 uppercase font-bold block">Tarih & Saat</span>
                    <strong class="text-slate-800" id="modalDate">-</strong>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100 space-y-0.5">
                    <span class="text-[10px] text-slate-400 uppercase font-bold block">Katılımcı Sayısı</span>
                    <strong class="text-slate-800" id="modalGuests">1 Kişi</strong>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100 space-y-0.5">
                    <span class="text-[10px] text-slate-400 uppercase font-bold block">Katılımcı</span>
                    <strong class="text-slate-800" id="modalCustomer">-</strong>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-100 space-y-0.5">
                    <span class="text-[10px] text-slate-400 uppercase font-bold block">IWC Bilet Kodu</span>
                    <strong class="text-emerald-700 font-mono" id="modalIwcId">-</strong>
                </div>
            </div>

            <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 space-y-1" id="modalHotelBox">
                <span class="text-[10px] font-bold text-amber-700 uppercase block">Alınış / Otel Bilgisi:</span>
                <span id="modalHotelName" class="font-semibold">-</span>
            </div>

            <div class="text-center pt-2">
                <div id="voucherQrCode" class="flex justify-center mb-2"></div>
                <p class="text-[10px] text-slate-400">
                    Etkinlik başlangıç noktasında bu QR kodu veya IWC rezervasyon numaranızı ibraz edebilirsiniz.
                </p>
            </div>
        </div>

        <div class="p-4 border-t border-slate-100 bg-slate-50 flex items-center justify-between">
            <button onclick="window.print()" class="px-4 py-2 bg-white hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl border border-slate-200 transition inline-flex items-center gap-1.5 shadow-sm">
                <i class="fa-solid fa-print"></i>
                <span>Yazdır / PDF</span>
            </button>
            <button onclick="closeVoucherModal()" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-xl transition">
                Kapat
            </button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function openVoucherModal(order) {
        if (!order || !order.is_voucher_ready) {
            alert('Voucher ve QR kod yalnızca IWC tarafından onaylanan (confirmed) siparişlerde görüntülenebilir.');
            return;
        }

        document.getElementById('modalOrderNo').innerText = order.order_no;
        document.getElementById('modalTourName').innerText = order.product_name;
        document.getElementById('modalVariant').innerText = order.variant_label || 'Standart Katılım';
        document.getElementById('modalDate').innerText = order.service_date;
        document.getElementById('modalGuests').innerText = order.quantity + ' Kişi';
        document.getElementById('modalCustomer').innerText = order.customer_first_name + ' ' + order.customer_last_name;
        document.getElementById('modalIwcId').innerText = '#' + order.iwc_order_id;

        const hotelBox = document.getElementById('modalHotelBox');
        if (order.hotel_name) {
            hotelBox.classList.remove('hidden');
            document.getElementById('modalHotelName').innerText = order.hotel_name;
        } else {
            hotelBox.classList.add('hidden');
        }

        const qrContainer = document.getElementById('voucherQrCode');
        qrContainer.innerHTML = '';
        if (typeof QRCode !== 'undefined') {
            new QRCode(qrContainer, {
                text: 'IWC-ORDER:' + order.iwc_order_id,
                width: 110,
                height: 110
            });
        }

        document.getElementById('voucherModal').classList.remove('hidden');
    }

    function closeVoucherModal() {
        document.getElementById('voucherModal').classList.add('hidden');
    }
</script>
@endpush
