
<x-filament-panels::page>

    <div
        x-data="{
            extractedRial: null,
            extractedToman: null,
            extractionError: '',

            readTgjuRate() {
                this.extractionError = '';

                const element = this.$root.querySelector(
                    '.tgju-widget-current-price'
                );

                if (!element) {
                    this.extractionError =
                        'قیمت دلار هنوز از TGJU بارگذاری نشده است.';
                    return;
                }

                const raw = (element.textContent || '')
                    .trim()
                    .replace(/[۰-۹]/g, d =>
                        '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)
                    )
                    .replace(/[٠-٩]/g, d =>
                        '٠١٢٣٤٥٦٧٨٩'.indexOf(d)
                    )
                    .replace(/[,٬\s]/g, '');

                if (!/^\d+$/.test(raw)) {
                    this.extractionError =
                        'ساختار عدد دریافتی معتبر نیست.';
                    return;
                }

                const rial = Number(raw);
                const toman = rial / 10;

                if (
                    !Number.isSafeInteger(rial) ||
                    toman <= 0 ||
                    toman > 10000000
                ) {
                    this.extractionError =
                        'نرخ دریافت‌شده خارج از محدوده مجاز است.';
                    return;
                }

                const currentRate = Number(
                    $wire.get('data.rate_toman') || 0
                );

                if (
                    currentRate > 0 &&
                    Math.abs(toman - currentRate) /
                    currentRate > 0.15
                ) {
                    const approved = window.confirm(
                        'نرخ TGJU با نرخ فعلی سیستم بیش از ۱۵٪ تفاوت دارد. آیا مطمئن هستید که می‌خواهید این نرخ را در فرم قرار دهید؟'
                    );

                    if (!approved) {
                        return;
                    }
                }

                this.extractedRial = rial;
                this.extractedToman = toman;

                // Update Filament form only.
                // No database save happens here.
                $wire.set('data.rate_toman', toman);
            }
        }"
        class="space-y-6"
    >

        <x-filament::section>
            <x-slot name="heading">
                تابلوی دلار TGJU
            </x-slot>

            <div wire:ignore dir="rtl">
                <tgju
                    type="ticker-single"
                    items="137203"
                    columns="dot"
                    token="webservice"
                ></tgju>
            </div>

            <div class="mt-4">
                <x-filament::button
                    type="button"
                    color="info"
                    icon="heroicon-o-arrow-down-tray"
                    x-on:click="readTgjuRate()"
                >
                    خواندن نرخ دلار از TGJU
                </x-filament::button>
            </div>

            <div
                x-show="extractedToman !== null"
                x-cloak
                class="mt-4"
            >
                <p>
                    نرخ استخراج‌شده:
                    <strong
                        x-text="Number(extractedToman).toLocaleString('en-US')"
                    ></strong>
                    تومان
                </p>

                <p class="text-sm text-gray-500">
                    نرخ در فرم قرار گرفت؛ برای اعمال روی
                    خدمات باید آن را ذخیره کنید.
                </p>
            </div>

            <p
                x-show="extractionError"
                x-text="extractionError"
                class="mt-3 text-sm text-red-600"
                x-cloak
            ></p>

        </x-filament::section>

        <form wire:submit="save" class="space-y-6">

            {{ $this->form }}

            <x-filament::button
                type="submit"
                icon="heroicon-o-check-circle"
                size="lg"
                wire:loading.attr="disabled"
                wire:target="save"
            >
                تأیید نرخ و به‌روزرسانی قیمت خدمات
            </x-filament::button>

        </form>

        <x-filament::section>
            <x-slot name="heading">
                اطلاعات نرخ ثبت‌شده
            </x-slot>

            <div class="space-y-2 text-sm">
                <p>
                    منبع:
                    {{ $currentSource === 'api'
                        ? 'API'
                        : 'ثبت توسط مدیر' }}
                </p>

                <p>
                    آخرین به‌روزرسانی:
                    {{ $lastUpdatedAt ?? 'هنوز ثبت نشده' }}
                </p>
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">
                قوانین قیمت‌گذاری
            </x-slot>

            <div class="space-y-2 text-sm">
                <p>
                    قیمت خدمات براساس نرخ دلار ثبت‌شده
                    در سیستم محاسبه می‌شود.
                </p>

                <p>
                    بیعانه ثابت و تومانی است.
                </p>

                <p>
                    قیمت رزروهای قبلی نباید با تغییر
                    نرخ دلار تغییر کند.
                </p>
            </div>
        </x-filament::section>

    </div>

    @once
        <script
            src="https://api.tgju.org/v1/widget/v2"
            defer
        ></script>
    @endonce

</x-filament-panels::page>
