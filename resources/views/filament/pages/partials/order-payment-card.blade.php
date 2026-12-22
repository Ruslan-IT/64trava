                @if($this->orderPayment)
                    @php
                        $payment = $this->orderPayment;
                        $isFlowPay = $payment->isFlowPay();
                        $isManualCrypto = $payment->isManualCrypto();
                        $cryptoIncoming = $this->cryptoIncoming;
                        $amlCheck = $cryptoIncoming?->latestAmlCheck;
                        $amlWarning = $cryptoIncoming
                            ? \App\Support\CryptoAmlStatus::managerWarning($cryptoIncoming->aml_status)
                            : null;
                        $amlNeedsAttention = $cryptoIncoming
                            && \App\Support\CryptoAmlStatus::requiresManagerAttention($cryptoIncoming->aml_status);
                        $amlIsChecking = $cryptoIncoming
                            && $cryptoIncoming->aml_status === \App\Support\CryptoAmlStatus::CHECKING;
                        $amlAlreadyBilled = $cryptoIncoming
                            && in_array($cryptoIncoming->aml_status, \App\Support\CryptoAmlStatus::terminalBilled(), true);
                        $canRunAml = $isManualCrypto
                            && $cryptoIncoming
                            && $cryptoIncoming->isAssigned()
                            && ! $amlIsChecking;
                        $paymentCardTitle = $isFlowPay
                            ? 'Оплата FlowPay'
                            : ($isManualCrypto ? 'Оплата криптовалютой' : 'Оплата СБП');
                        $paymentCardDescription = $isFlowPay
                            ? 'Статус криптоплатежа. Подтверждение приходит по webhook FlowPay.'
                            : ($isManualCrypto
                                ? 'Ручной BTC/USDT. AML — отдельно от статуса оплаты. Подтверждение только менеджером.'
                                : 'Чек покупателя и подтверждение поступления денег');
                    @endphp
                    <div class="filament-card{{ $isManualCrypto ? ' crypto-payment-card' : '' }}">
                        <div class="card-header">
                            <h2 class="card-title">
                                {{ $paymentCardTitle }}
                            </h2>
                            <div class="card-description">
                                {{ $paymentCardDescription }}
                            </div>
                        </div>

                        <div class="card-body">
                            <div class="summary-list">
                                <div class="summary-row">
                                    <span class="summary-label">Статус оплаты</span>
                                    <span class="summary-value">
                                        {{ $this->paymentStatusLabel() }}
                                    </span>
                                </div>

                                <div class="summary-row">
                                    <span class="summary-label">Сумма</span>
                                    <span class="summary-value">
                                        {{ number_format((float) $payment->amount, 0, '.', ' ') }} ₽
                                    </span>
                                </div>

                                @if($isFlowPay)
                                    @if(filled($payment->charge_amount))
                                        <div class="summary-row">
                                            <span class="summary-label">Сумма FlowPay</span>
                                            <span class="summary-value">
                                                {{ number_format((float) $payment->charge_amount, 2, '.', ' ') }}
                                                {{ $payment->charge_currency ?: 'USD' }}
                                            </span>
                                        </div>
                                    @endif

                                    @if(filled($payment->external_id))
                                        <div class="summary-row">
                                            <span class="summary-label">Charge ID</span>
                                            <span class="summary-value">
                                                {{ $payment->external_id }}
                                            </span>
                                        </div>
                                    @endif

                                    @if(filled($payment->pay_currency) || filled($payment->pay_amount))
                                        <div class="summary-row">
                                            <span class="summary-label">Крипта</span>
                                            <span class="summary-value">
                                                {{ trim(($payment->pay_amount ?: '').' '.($payment->pay_currency ?: '')) ?: '—' }}
                                            </span>
                                        </div>
                                    @endif
                                @elseif($isManualCrypto)
                                    <div class="summary-row">
                                        <span class="summary-label">К оплате</span>
                                        <span class="summary-value">
                                            {{ trim(($payment->pay_amount ?: '').' '.($payment->pay_currency ?: '')) ?: '—' }}
                                        </span>
                                    </div>
                                    <div class="summary-row">
                                        <span class="summary-label">Сеть счёта</span>
                                        <span class="summary-value">
                                            {{ data_get($payment->payment_details, 'network', '—') }}
                                        </span>
                                    </div>
                                    <div class="summary-row">
                                        <span class="summary-label">Адрес счёта</span>
                                        <span class="summary-value" style="word-break:break-all;">
                                            {{ data_get($payment->payment_details, 'wallet_address', '—') }}
                                        </span>
                                    </div>
                                    <div class="summary-row">
                                        <span class="summary-label">Счёт действует до</span>
                                        <span class="summary-value">
                                            {{ $payment->expires_at?->format('d.m.Y H:i') ?: '—' }}
                                        </span>
                                    </div>
                                @else
                                    <div class="summary-row">
                                        <span class="summary-label">Чек загружен</span>
                                        <span class="summary-value">
                                            {{ $payment->receipt_uploaded_at?->format('d.m.Y H:i') ?: '—' }}
                                        </span>
                                    </div>
                                @endif

                                @if($payment->paid_at)
                                    <div class="summary-row">
                                        <span class="summary-label">Подтверждён</span>
                                        <span class="summary-value">
                                            {{ $payment->paid_at->format('d.m.Y H:i') }}
                                        </span>
                                    </div>
                                @endif

                                @if(filled($payment->rejection_reason))
                                    <div class="summary-row">
                                        <span class="summary-label">Причина отказа</span>
                                        <span class="summary-value">
                                            {{ $payment->rejection_reason }}
                                        </span>
                                    </div>
                                @endif
                            </div>

                            @if($isManualCrypto)
                                <div class="summary-list" style="margin-top:1rem;padding-top:1rem;border-top:1px solid rgba(0,0,0,.08);">
                                    <div class="summary-row">
                                        <span class="summary-label">Входящая TX</span>
                                        <span class="summary-value">
                                            {{ $cryptoIncoming?->isAssigned() ? 'Сопоставлена' : 'Ещё не сопоставлена' }}
                                        </span>
                                    </div>

                                    @if($cryptoIncoming)
                                        <div class="summary-row">
                                            <span class="summary-label">Валюта</span>
                                            <span class="summary-value">{{ $cryptoIncoming->assetLabel() }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Сеть</span>
                                            <span class="summary-value">{{ $cryptoIncoming->networkLabel() }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Сумма TX</span>
                                            <span class="summary-value">{{ $cryptoIncoming->amount }} {{ $cryptoIncoming->assetLabel() }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">TXID</span>
                                            <span class="summary-value" style="word-break:break-all;">{{ $cryptoIncoming->txid }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Адрес получения</span>
                                            <span class="summary-value" style="word-break:break-all;">{{ $cryptoIncoming->to_address }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Подтверждения</span>
                                            <span class="summary-value">{{ $cryptoIncoming->confirmations ?? 0 }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Обнаружена</span>
                                            <span class="summary-value">{{ $cryptoIncoming->detected_at?->format('d.m.Y H:i') ?: '—' }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Match</span>
                                            <span class="summary-value">{{ $cryptoIncoming->matchStatusLabel() }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Статус API GetBlock</span>
                                            <span class="summary-value">{{ $amlCheck?->apiStatusLabel() ?? 'Нет данных' }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Оценка риска GetBlock</span>
                                            <span class="summary-value">{{ $amlCheck?->riskAssessmentLabel() ?? 'Нет данных' }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Внутренний статус магазина</span>
                                            <span class="summary-value">{{ $cryptoIncoming->amlStatusLabel() }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">riskScore</span>
                                            <span class="summary-value">
                                                {{ $amlCheck?->rawRiskScore() ?? $cryptoIncoming->aml_risk_score ?? '—' }}
                                            </span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Контрагент</span>
                                            <span class="summary-value">{{ $amlCheck?->counterpartyNameLabel() ?? 'Нет данных' }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Тип контрагента</span>
                                            <span class="summary-value">{{ $amlCheck?->counterpartyTypeLabel() ?? 'Нет данных' }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Risk band GetBlock</span>
                                            <span class="summary-value">
                                                @if($cryptoIncoming->aml_provider_category)
                                                    {{ $cryptoIncoming->aml_provider_category }} ({{ $cryptoIncoming->providerCategoryLabel() }})
                                                @else
                                                    Нет данных
                                                @endif
                                            </span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">reportId</span>
                                            <span class="summary-value" style="word-break:break-all;">
                                                {{ $amlCheck?->report_id ?: '—' }}
                                            </span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">AML проверено</span>
                                            <span class="summary-value">
                                                {{ $cryptoIncoming->aml_checked_at?->format('d.m.Y H:i') ?: '—' }}
                                            </span>
                                        </div>
                                        @if(filled($amlCheck?->error_message))
                                            <div class="summary-row">
                                                <span class="summary-label">Ошибка AML</span>
                                                <span class="summary-value" style="word-break:break-word;">
                                                    {{ $amlCheck->error_message }}
                                                </span>
                                            </div>
                                        @endif
                                        @if($cryptoIncoming->explorerUrl())
                                            <div class="summary-row">
                                                <span class="summary-label">Explorer</span>
                                                <span class="summary-value crypto-explorer-value">
                                                    <a href="{{ $cryptoIncoming->explorerUrl() }}" target="_blank" rel="noopener">
                                                        Открыть в Explorer ↗
                                                    </a>
                                                    @if($cryptoIncoming->explorerHint())
                                                        <span class="crypto-explorer-hint">{{ $cryptoIncoming->explorerHint() }}</span>
                                                    @endif
                                                </span>
                                            </div>
                                        @endif
                                    @endif

                                    @php
                                        $unresolvedIncoming = $this->unresolvedCryptoIncoming;
                                    @endphp
                                    @if($unresolvedIncoming->isNotEmpty())
                                        <div class="payment-empty-note" style="margin-top:0.75rem;border-left:3px solid #c2410c;padding-left:0.75rem;">
                                            Есть несопоставленные входящие транзакции. Заказ вручную не выбирается автоматически.
                                        </div>
                                        @foreach($unresolvedIncoming as $unresolvedTx)
                                            <div class="summary-list" style="margin-top:0.75rem;">
                                                <div class="summary-row">
                                                    <span class="summary-label">TXID</span>
                                                    <span class="summary-value" style="word-break:break-all;">{{ $unresolvedTx->txid }}</span>
                                                </div>
                                                <div class="summary-row">
                                                    <span class="summary-label">Сумма / Match</span>
                                                    <span class="summary-value">
                                                        {{ $unresolvedTx->amount }} {{ $unresolvedTx->assetLabel() }}
                                                        · {{ $unresolvedTx->matchStatusLabel() }}
                                                        @if($unresolvedTx->needsManualResolution())
                                                            · {{ $unresolvedTx->holdReasonLabel() }}
                                                        @endif
                                                        @if($unresolvedTx->occurred_at)
                                                            · {{ $unresolvedTx->occurred_at->format('d.m.Y H:i') }}
                                                        @endif
                                                    </span>
                                                </div>
                                                <div class="summary-row">
                                                    <span class="summary-label">Адрес</span>
                                                    <span class="summary-value" style="word-break:break-all;">{{ $unresolvedTx->to_address }}</span>
                                                </div>
                                                <div class="summary-row">
                                                    <span class="summary-label">Подтверждения</span>
                                                    <span class="summary-value">{{ $unresolvedTx->confirmations ?? 0 }}</span>
                                                </div>
                                                <div class="summary-row">
                                                    <span class="summary-label">Ручное решение</span>
                                                    <span class="summary-value">
                                                        <a href="{{ $this->cryptoIncomingViewUrl($unresolvedTx) }}">
                                                            Открыть TX и выбрать заказ
                                                        </a>
                                                    </span>
                                                </div>
                                            </div>
                                        @endforeach
                                    @endif

                                    @php
                                        try {
                                            $amlUsageLabel = app(\App\Services\CryptoAmlCheckService::class)->usageSnapshot()['label'] ?? null;
                                        } catch (\Throwable) {
                                            $amlUsageLabel = 'Остаток AML недоступен';
                                        }
                                    @endphp
                                    @if($amlUsageLabel)
                                        <div class="summary-row">
                                            <span class="summary-label">Остаток GetBlock</span>
                                            <span class="summary-value" style="word-break:break-word;">{{ $amlUsageLabel }}</span>
                                        </div>
                                    @endif
                                </div>

                                @if($amlWarning)
                                    <div class="payment-empty-note" style="margin-top:0.75rem;{{ $amlNeedsAttention ? 'border-left:3px solid #c2410c;padding-left:0.75rem;' : '' }}">
                                        {{ $amlWarning }}
                                    </div>
                                @endif

                                <div class="payment-actions" style="margin-top:0.75rem;">
                                    <button
                                        type="button"
                                        wire:click="refreshGetBlockAmlUsage"
                                        class="filament-button filament-button-secondary"
                                        style="width:100%;"
                                    >
                                        Проверить GetBlock.net (ping)
                                    </button>
                                </div>

                                @if($amlNeedsAttention && $amlCheck && is_array($amlCheck->response_payload))
                                    <details style="margin-top:0.75rem;">
                                        <summary>Детали ответа GetBlock</summary>
                                        <pre style="white-space:pre-wrap;word-break:break-word;font-size:12px;max-height:240px;overflow:auto;">{{ json_encode($amlCheck->response_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                    </details>
                                @elseif($amlNeedsAttention && filled($amlCheck?->error_message))
                                    <div class="payment-empty-note" style="margin-top:0.75rem;">
                                        Ошибка AML: {{ $amlCheck->error_message }}
                                    </div>
                                @endif

                                @if($amlIsChecking)
                                    <div class="payment-empty-note" style="margin-top:0.75rem;">
                                        AML-проверка выполняется. Не запускайте повторный платный запрос, пока статус CHECKING.
                                        Если воркер упал — снимите зависание (без HTTP) и при необходимости сделайте «Повторная AML».
                                    </div>
                                    <div class="payment-actions" style="margin-top:0.75rem;">
                                        <button
                                            type="button"
                                            wire:click="abandonCryptoAmlChecking"
                                            wire:confirm="Снять зависание CHECKING без нового запроса к GetBlock? Статус станет UNKNOWN."
                                            class="filament-button filament-button-secondary"
                                            style="width:100%;"
                                        >
                                            Снять зависание AML (без HTTP)
                                        </button>
                                    </div>
                                @elseif($canRunAml)
                                    <div class="payment-actions" style="margin-top:1rem;">
                                        @if($amlAlreadyBilled)
                                            <button
                                                type="button"
                                                wire:click="runCryptoAmlCheck(true)"
                                                wire:confirm="Повторная AML-проверка — платный запрос к GetBlock. GetBlock не даёт Idempotency-Key для AML. Продолжить?"
                                                class="filament-button filament-button-secondary"
                                                style="width:100%;"
                                            >
                                                Повторная AML (платно)
                                            </button>
                                        @else
                                            <button
                                                type="button"
                                                wire:click="runCryptoAmlCheck(false)"
                                                wire:confirm="Запуск AML GetBlock — платный запрос. Продолжить?"
                                                class="filament-button filament-button-secondary"
                                                style="width:100%;"
                                            >
                                                Запустить AML (платно)
                                            </button>
                                        @endif
                                    </div>
                                @endif
                            @endif

                            @if(! $isFlowPay && ! $isManualCrypto)
                                @if(filled($payment->receipt_path))
                                    <div class="payment-receipt">
                                        @php
                                            $receiptIsImage = in_array(
                                                strtolower(pathinfo($payment->receipt_path, PATHINFO_EXTENSION)),
                                                ['jpg', 'jpeg', 'png', 'gif', 'webp'],
                                                true
                                            );
                                        @endphp

                                        @if($receiptIsImage)
                                            <a
                                                href="{{ route('admin.orders.receipt', $order['number']) }}"
                                                target="_blank"
                                                rel="noopener"
                                                style="display:block;"
                                            >
                                                <img
                                                    src="{{ route('admin.orders.receipt', $order['number']) }}"
                                                    alt="Чек оплаты"
                                                >
                                            </a>
                                        @endif

                                        <div class="payment-receipt-actions">
                                            <button
                                                type="button"
                                                wire:click="downloadReceipt"
                                                class="filament-button filament-button-secondary"
                                            >
                                                Скачать чек
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div class="payment-empty-note">
                                        Покупатель ещё не загрузил чек.
                                    </div>
                                @endif
                            @endif

                            @if($payment->canBeConfirmed() || $payment->canBeRejected())
                                <div class="payment-actions">
                                    @if($payment->canBeConfirmed())
                                        <button
                                            type="button"
                                            wire:click="confirmPayment"
                                            wire:confirm="{{ $this->cryptoConfirmConfirmText() }}"
                                            class="filament-button filament-button-primary"
                                            style="width:100%;"
                                        >
                                            Деньги поступили — оплачен
                                        </button>
                                    @endif

                                    @if($payment->canBeRejected())
                                        <div>
                                            <label
                                                for="rejectionReason"
                                                class="payment-reject-label"
                                            >
                                                Причина отклонения
                                            </label>
                                            <textarea
                                                id="rejectionReason"
                                                wire:model="rejectionReason"
                                                rows="3"
                                                class="payment-reject-input"
                                                placeholder="Например: неверная сумма перевода"
                                            ></textarea>
                                            @error('rejectionReason')
                                                <div class="payment-reject-error">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <button
                                            type="button"
                                            wire:click="rejectPayment"
                                            wire:confirm="{{ $isManualCrypto ? 'Отклонить этот криптоплатёж?' : 'Отклонить этот чек?' }}"
                                            class="filament-button filament-button-danger"
                                            style="width:100%;"
                                        >
                                            Отклонить оплату
                                        </button>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>

                    @if($isManualCrypto && $cryptoIncoming)
                        @include('filament.pages.partials.aml-getblock-report', ['incoming' => $cryptoIncoming])
                    @endif
                @endif
