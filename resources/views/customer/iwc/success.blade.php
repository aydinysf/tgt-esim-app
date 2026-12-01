@extends('layouts.app')

@section('title', $order->isIwcConfirmed() ? 'Rezervasyon Onaylandı' : ($order->isVoided() ? 'Rezervasyon Başarısız — Ücret Tahsil Edilmedi' : 'Sipariş Durumu'))

@section('content')
@php
    $allErrors = $order->getAllIwcErrors();
@endphp
<div class="max-w-2xl mx-auto py-8">
    <div class="glass-card rounded-3xl p-8 bg-white border border-slate-200 shadow-xl text-center space-y-6">
        @if($order->isIwcConfirmed())
            <!-- Confirmed Icon -->
            <div class="w-20 h-20 mx-auto rounded-3xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-3xl border-2 border-emerald-200 shadow-sm">
                <i class="fa-solid fa-check"></i>
            </div>
            <div>
                <span class="px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider bg-emerald-100 text-emerald-800 border border-emerald-200 inline-block mb-2">
                    Ödeme Başarılı • IWC Onaylı
                </span>
                <h1 class="text-2xl md:text-3xl font-black text-slate-900 tracking-tight">
                    Rezervasyonunuz Onaylandı!
                </h1>
                <p class="text-xs md:text-sm text-slate-500 mt-2 max-w-md mx-auto">
                    Ödemeniz tahsil edilmiş ve rezervasyonunuz Istanbul Welcome Card tarafından onaylanmıştır. Voucher / QR biletinize siparişlerim ekranından erişebilirsiniz.
                </p>
            </div>
        @elseif($order->iwc_order_id && $order->isPaid())
            <!-- Submitted to IWC, awaiting IWC review -->
            <div class="w-20 h-20 mx-auto rounded-3xl bg-blue-50 text-blue-600 flex items-center justify-center text-3xl border-2 border-blue-200 shadow-sm">
                <i class="fa-solid fa-hourglass-half"></i>
            </div>
            <div>
                <span class="px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider bg-blue-100 text-blue-800 border border-blue-200 inline-block mb-2">
                    Ödeme Alındı • IWC Onayı Bekleniyor
                </span>
                <h1 class="text-2xl md:text-3xl font-black text-slate-900 tracking-tight">
                    Rezervasyonunuz IWC'ye İletildi
                </h1>
                <p class="text-xs md:text-sm text-slate-500 mt-2 max-w-md mx-auto">
                    Rezervasyonunuz IWC sistemine <strong>#{{ $order->iwc_order_id }}</strong> numarasıyla kaydedildi. IWC onayı tamamlandığında QR kodlu voucher'ınız otomatik olarak aktifleşecektir.
                </p>
            </div>
        @elseif($order->isVoided())
            <!-- IWC rejected and Stripe authorization was voided (NO charge!) -->
            <div class="w-20 h-20 mx-auto rounded-3xl bg-rose-50 text-rose-600 flex items-center justify-center text-3xl border-2 border-rose-200 shadow-sm">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <div>
                <span class="px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider bg-indigo-100 text-indigo-800 border border-indigo-200 inline-block mb-2">
                    Provizyon İptal Edildi • Kartınızdan Ücret Alınmadı
                </span>
                <h1 class="text-2xl md:text-3xl font-black text-slate-900 tracking-tight">
                    Rezervasyon Oluşturulamadı
                </h1>
                <p class="text-xs md:text-sm text-slate-500 mt-2 max-w-md mx-auto">
                    Istanbul Welcome Card sağlayıcısı bu siparişi reddettiği için kartınızdaki ön provizyon anında iptal edilmiştir. Herhangi bir tahsilat yapılmamıştır.
                </p>

                @if(!empty($allErrors))
                    <div class="mt-3 p-3.5 bg-rose-50 border border-rose-200 rounded-xl text-rose-900 text-xs max-w-md mx-auto text-left space-y-1">
                        <div class="font-bold text-rose-700"><i class="fa-solid fa-circle-exclamation mr-1"></i> Sağlayıcı Hata Detayları:</div>
                        @foreach($allErrors as $errLine)
                            <div class="font-mono text-[11px]">• {{ $errLine }}</div>
                        @endforeach
                    </div>
                @endif
            </div>
        @else
            <!-- Fallback pending / stuck state -->
            <div class="w-20 h-20 mx-auto rounded-3xl bg-amber-50 text-amber-600 flex items-center justify-center text-3xl border-2 border-amber-200 shadow-sm">
                <i class="fa-solid fa-clock-rotate-left"></i>
            </div>
            <div>
                <span class="px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider bg-amber-100 text-amber-800 border border-amber-200 inline-block mb-2">
                    {{ $order->isPaid() ? 'Ödeme Alındı • IWC İletim Bekleniyor' : 'Ödeme Bekleniyor' }}
                </span>
                <h1 class="text-2xl md:text-3xl font-black text-slate-900 tracking-tight">
                    {{ $order->isPaid() ? 'Sağlayıcı İletimi Bekleniyor' : 'Ödeme Tamamlanmadı' }}
                </h1>

                @if(!empty($allErrors))
                    <div class="mt-3 p-3.5 bg-rose-50 border border-rose-200 rounded-xl text-rose-900 text-xs max-w-md mx-auto text-left space-y-1">
                        <div class="font-bold text-rose-700"><i class="fa-solid fa-circle-exclamation mr-1"></i> Sağlayıcı Hata Detayları:</div>
                        @foreach($allErrors as $errLine)
                            <div class="font-mono text-[11px]">• {{ $errLine }}</div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        <!-- Reservation Details Summary Card -->
        <div class="p-6 rounded-2xl bg-slate-50 border border-slate-200 text-left space-y-3.5 text-xs">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                <span class="text-slate-500 font-semibold">Takip Referans No:</span>
                <span class="font-mono font-black text-slate-900">{{ $order->order_no }}</span>
            </div>

            <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                <span class="text-slate-500 font-semibold">IWC Sistem Durumu:</span>
                @if($order->iwc_order_id)
                    <span class="font-mono font-black {{ $order->isIwcConfirmed() ? 'text-emerald-700 bg-emerald-50 border-emerald-200' : 'text-blue-700 bg-blue-50 border-blue-200' }} px-2 py-0.5 rounded border">
                        IWC #{{ $order->iwc_order_id }} ({{ ucfirst($order->iwc_order_status ?? 'Beklemede') }})
                    </span>
                @elseif($order->isVoided())
                    <span class="font-bold text-rose-700 bg-rose-50 px-2 py-0.5 rounded border border-rose-200">
                        Reddedildi (Provizyon İptal)
                    </span>
                @else
                    <span class="font-bold text-amber-700 bg-amber-50 px-2 py-0.5 rounded border border-amber-200">
                        IWC'ye İletilmedi
                    </span>
                @endif
            </div>

            <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                <span class="text-slate-500 font-semibold">Tur / Deneyim:</span>
                <span class="font-bold text-slate-800 text-right">{{ $order->product_name }}</span>
            </div>

            @if($order->variant_label)
                <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                    <span class="text-slate-500 font-semibold">Paket / Seçenek:</span>
                    <span class="font-semibold text-slate-700">{{ $order->variant_label }}</span>
                </div>
            @endif

            <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                <span class="text-slate-500 font-semibold">Etkinlik Tarihi:</span>
                <span class="font-extrabold text-amber-700 bg-amber-50 px-2 py-0.5 rounded border border-amber-200">{{ $order->service_date }}</span>
            </div>

            <div class="flex items-center justify-between pb-3 border-b border-slate-200">
                <span class="text-slate-500 font-semibold">Katılımcı:</span>
                <span class="font-semibold text-slate-800">{{ $order->customer_first_name }} {{ $order->customer_last_name }} ({{ $order->quantity }} Kişi)</span>
            </div>

            <div class="flex items-center justify-between pt-1">
                <span class="text-sm font-extrabold text-slate-900">{{ $order->isVoided() ? 'İptal Edilen Provizyon:' : 'Tutar (EUR):' }}</span>
                <span class="text-xl font-black {{ $order->isVoided() ? 'text-slate-400 line-through' : 'text-emerald-700' }}">€{{ number_format($order->total_amount, 2) }}</span>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="flex flex-col sm:flex-row items-center justify-center gap-3 pt-2">
            @if($order->isPaid() && empty($order->iwc_order_id))
                <form action="{{ route('customer.iwc.orders.retry-iwc', $order->id) }}" method="POST" class="w-full sm:w-auto">
                    @csrf
                    <button type="submit" class="w-full sm:w-auto px-6 py-3 bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold text-xs rounded-xl transition shadow-md flex items-center justify-center gap-2">
                        <i class="fa-solid fa-rotate-right text-xs"></i>
                        <span>IWC'ye Yeniden İlet</span>
                    </button>
                </form>
            @elseif($order->isPaid() && $order->iwc_order_id && !$order->isIwcConfirmed())
                <form action="{{ route('customer.iwc.orders.refresh-status', $order->id) }}" method="POST" class="w-full sm:w-auto">
                    @csrf
                    <button type="submit" class="w-full sm:w-auto px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white font-extrabold text-xs rounded-xl transition shadow-md flex items-center justify-center gap-2">
                        <i class="fa-solid fa-arrows-rotate text-xs"></i>
                        <span>Onay Durumunu Sorgula</span>
                    </button>
                </form>
            @endif

            <a href="{{ route('customer.iwc.orders') }}" class="w-full sm:w-auto px-6 py-3 bg-amber-500 hover:bg-amber-600 text-white font-extrabold text-xs rounded-xl transition shadow-md flex items-center justify-center gap-2">
                <i class="fa-solid fa-ticket text-xs"></i>
                <span>Satın Alınan Turlarıma Git</span>
            </a>
            <a href="{{ route('customer.iwc.index') }}" class="w-full sm:w-auto px-6 py-3 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition flex items-center justify-center gap-2">
                <i class="fa-solid fa-compass text-xs"></i>
                <span>Yeni Turları İncele</span>
            </a>
        </div>
    </div>
</div>
@endsection
