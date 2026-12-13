
<?php if (isset($component)) { $__componentOriginalb525200bfa976483b4eaa0b7685c6e24 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalb525200bfa976483b4eaa0b7685c6e24 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'filament-widgets::components.widget','data' => []] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? (array) $attributes->getIterator() : [])); ?>
<?php $component->withName('filament-widgets::widget'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag && $constructor = (new ReflectionClass(Illuminate\View\AnonymousComponent::class))->getConstructor()): ?>
<?php $attributes = $attributes->except(collect($constructor->getParameters())->map->getName()->all()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
    <?php if (isset($component)) { $__componentOriginalee08b1367eba38734199cf7829b1d1e9 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalee08b1367eba38734199cf7829b1d1e9 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'filament::components.section.index','data' => []] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? (array) $attributes->getIterator() : [])); ?>
<?php $component->withName('filament::section'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag && $constructor = (new ReflectionClass(Illuminate\View\AnonymousComponent::class))->getConstructor()): ?>
<?php $attributes = $attributes->except(collect($constructor->getParameters())->map->getName()->all()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>

        <div wire:ignore class="relative">

            <div class="flex items-center justify-between gap-4">

                <div>
                    <h3 class="text-base font-bold text-gray-950 dark:text-white">
                        قیمت لحظه‌ای دلار
                    </h3>

                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        نرخ آنلاین تابلوی TGJU
                    </p>
                </div>

                <span
                    class="rounded-lg bg-primary-50 px-3 py-1 text-xs font-medium text-primary-700 dark:bg-primary-500/10 dark:text-primary-400"
                >
                    TGJU
                </span>

            </div>

            <div class="mt-5">

                <div
                    data-live-dollar-price
                    class="text-3xl font-bold text-gray-950 dark:text-white"
                >
                    در حال دریافت نرخ...
                </div>

                <div
                    data-live-dollar-rial
                    class="mt-2 text-sm text-gray-500 dark:text-gray-400"
                >
                    اتصال به تابلوی دلار
                </div>

                <div
                    data-tgju-status
                    class="mt-2 text-xs text-gray-400"
                >
                    در حال بارگذاری ویجت TGJU
                </div>

            </div>

            <p class="mt-5 text-xs text-gray-500 dark:text-gray-400">
                این نرخ صرفاً نمایشی است و قیمت خدمات را تغییر نمی‌دهد.
            </p>

            <!-- TGJU source widget -->

            <div
                data-tgju-source
                aria-hidden="true"
                style="
                    position: absolute;
                    left: -10000px;
                    top: 0;
                    width: 420px;
                    overflow: hidden;
                "
            >
                <tgju
                    type="ticker-single"
                    items="137203"
                    columns="dot"
                    token="webservice"
                ></tgju>
            </div>

        </div>

     <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalee08b1367eba38734199cf7829b1d1e9)): ?>
<?php $attributes = $__attributesOriginalee08b1367eba38734199cf7829b1d1e9; ?>
<?php unset($__attributesOriginalee08b1367eba38734199cf7829b1d1e9); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalee08b1367eba38734199cf7829b1d1e9)): ?>
<?php $component = $__componentOriginalee08b1367eba38734199cf7829b1d1e9; ?>
<?php unset($__componentOriginalee08b1367eba38734199cf7829b1d1e9); ?>
<?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalb525200bfa976483b4eaa0b7685c6e24)): ?>
<?php $attributes = $__attributesOriginalb525200bfa976483b4eaa0b7685c6e24; ?>
<?php unset($__attributesOriginalb525200bfa976483b4eaa0b7685c6e24); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalb525200bfa976483b4eaa0b7685c6e24)): ?>
<?php $component = $__componentOriginalb525200bfa976483b4eaa0b7685c6e24; ?>
<?php unset($__componentOriginalb525200bfa976483b4eaa0b7685c6e24); ?>
<?php endif; ?>

    <?php
        $__scriptKey = '346411465-0';
        ob_start();
    ?>
<script>
    (() => {

        const root = $wire.$el;

        const priceElement = root.querySelector(
            '[data-live-dollar-price]'
        );

        const rialElement = root.querySelector(
            '[data-live-dollar-rial]'
        );

        const statusElement = root.querySelector(
            '[data-tgju-status]'
        );

        const sourceElement = root.querySelector(
            '[data-tgju-source]'
        );

        if (
            !priceElement ||
            !rialElement ||
            !statusElement ||
            !sourceElement
        ) {
            console.error(
                '[TGJU] Required widget elements not found.'
            );
            return;
        }

        let hasReceivedPrice = false;
        let lastRial = null;

        const formatter = new Intl.NumberFormat('fa-IR', {
            maximumFractionDigits: 0
        });

        function normalizeDigits(value) {

            const persian = '۰۱۲۳۴۵۶۷۸۹';
            const arabic = '٠١٢٣٤٥٦٧٨٩';

            return String(value ?? '')
                .replace(/[۰-۹]/g, digit =>
                    String(persian.indexOf(digit))
                )
                .replace(/[٠-٩]/g, digit =>
                    String(arabic.indexOf(digit))
                );
        }

        function readDollarPrice() {

            const priceNode = sourceElement.querySelector(
                '.tgju-widget-current-price'
            );

            if (!priceNode) {
                return false;
            }

            const text = normalizeDigits(
                priceNode.textContent
            ).trim();

            const normalized = text
                .replace(/[,٬.\s]/g, '')
                .replace(/[^\d]/g, '');

            if (!/^\d+$/.test(normalized)) {
                return false;
            }

            const rial = Number(normalized);

            if (
                !Number.isFinite(rial) ||
                rial <= 0 ||
                rial > 1000000000
            ) {
                return false;
            }

            if (rial === lastRial) {
                return true;
            }

            lastRial = rial;
            hasReceivedPrice = true;

            // TGJU provides Rial.
            // Dentistry uses Toman.

            const toman = rial / 10;

            priceElement.textContent =
                formatter.format(toman) + ' تومان';

            rialElement.textContent =
                'قیمت تابلو: ' +
                formatter.format(rial) +
                ' ریال';

            statusElement.textContent =
                'نرخ از تابلوی TGJU دریافت شد';

            return true;
        }

        // Watch changes made by TGJU.

        const observer = new MutationObserver(() => {
            readDollarPrice();
        });

        observer.observe(sourceElement, {
            childList: true,
            subtree: true,
            characterData: true
        });

        // Also check periodically in case
        // the provider updates its DOM differently.

        const checkInterval = setInterval(() => {
            readDollarPrice();
        }, 2000);

        // Load the official widget.

        const tgjuScript = document.createElement('script');

        tgjuScript.src =
            'https://api.tgju.org/v1/widget/v2';

        tgjuScript.async = true;

        tgjuScript.onload = () => {
            statusElement.textContent =
                'اسکریپت تابلو بارگذاری شد';

            readDollarPrice();
        };

        tgjuScript.onerror = () => {

            if (!hasReceivedPrice) {
                priceElement.textContent =
                    'دریافت نرخ ناموفق بود';

                rialElement.textContent =
                    'اتصال به سرور TGJU برقرار نشد';
            }

            statusElement.textContent =
                'خطا در بارگذاری اسکریپت TGJU';

            console.error(
                '[TGJU] Failed to load widget script.'
            );
        };

        document.head.appendChild(tgjuScript);

        // Do not show a permanent loading message.

        const timeout = setTimeout(() => {

            if (hasReceivedPrice) {
                return;
            }

            priceElement.textContent =
                'نرخ در دسترس نیست';

            rialElement.textContent =
                'قیمت از تابلو دریافت نشد';

            statusElement.textContent =
                'ویجت TGJU قیمت قابل خواندن برنگرداند';

            console.warn(
                '[TGJU] Price element not found or invalid.',
                sourceElement.innerHTML
            );

        }, 15000);

        readDollarPrice();

        // Cleanup on Livewire navigation.

        document.addEventListener(
            'livewire:navigating',
            () => {
                observer.disconnect();
                clearInterval(checkInterval);
                clearTimeout(timeout);
            },
            { once: true }
        );

    })();
</script>
    <?php
        $__output = ob_get_clean();

        \Livewire\store($this)->push('scripts', $__output, $__scriptKey)
    ?>
<?php /**PATH D:\laragon\www\Dentistry-back\resources\views/filament/widgets/live-dollar-rate-widget.blade.php ENDPATH**/ ?>