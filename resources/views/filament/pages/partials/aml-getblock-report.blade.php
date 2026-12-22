@php
    use App\Support\CryptoAmlStatus;
    use App\Support\GetBlockAmlReport;

    $checks = $incoming->relationLoaded('amlChecks')
        ? $incoming->amlChecks->sortByDesc('id')->values()
        : $incoming->amlChecks()->orderByDesc('id')->get();
@endphp

<div class="filament-card">
    <div class="card-header">
        <h2 class="card-title">Проверка AML — GetBlock.net</h2>
        <div class="card-description">
            AML оценивает риск и не подтверждает оплату. Решение по заказу остаётся за менеджером.
        </div>
    </div>
    <div class="card-body">
        @if($checks->isEmpty())
            <div class="payment-empty-note" style="margin-top:0;">Сохранённых AML-проверок пока нет.</div>
        @else
            @foreach($checks as $index => $check)
                @php
                    $payload = is_array($check->response_payload) ? $check->response_payload : null;
                    $report = GetBlockAmlReport::check($payload);
                    $signals = GetBlockAmlReport::signalRows($payload);
                    $pdf = $check->pdfLink();
                    $share = $check->shareLink();
                    $risk = data_get($report, 'report.riskscore');
                    $riskRaw = GetBlockAmlReport::field($payload, 'riskscore_raw');
                    if ($riskRaw === null || $riskRaw === '') {
                        $riskRaw = $risk;
                    }
                    $fiat = data_get($report, 'report.fiat');
                    $fiatCode = data_get($report, 'report.fiat_code_effective');
                    $jsonId = 'aml-json-'.$check->id;
                @endphp

                <details @if($index === 0) open @endif style="margin-top: {{ $index === 0 ? '0' : '12px' }};">
                    <summary style="cursor:pointer;font-weight:600;">
                        Проверка #{{ $check->id }}
                        · API {{ $check->apiStatusLabel() }}
                        · GetBlock {{ $check->riskAssessmentLabel() }}
                        · магазин {{ CryptoAmlStatus::label($check->status) }}
                        · {{ $check->checked_at?->format('d.m.Y H:i') ?: ($check->created_at?->format('d.m.Y H:i') ?: 'Нет данных') }}
                        · {{ $check->report_id ?: 'Нет данных' }}
                    </summary>

                    <div class="aml-report-grid" style="margin-top:12px;">
                        <div class="aml-report-item">
                            <span class="aml-report-label">Статус API GetBlock</span>
                            <span class="aml-report-value">{{ $check->apiStatusLabel() }}</span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">Оценка риска GetBlock</span>
                            <span class="aml-report-value">{{ $check->riskAssessmentLabel() }}</span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">Внутренний статус магазина</span>
                            <span class="aml-report-value">{{ CryptoAmlStatus::label($check->status) }}</span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">Провайдер аналитики</span>
                            <span class="aml-report-value">{{ GetBlockAmlReport::display($report['provider'] ?? data_get($report, 'report.provider')) }}</span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">Risk score</span>
                            <span class="aml-report-value">{{ GetBlockAmlReport::display($risk) }}</span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">Risk score raw</span>
                            <span class="aml-report-value">{{ GetBlockAmlReport::display($riskRaw) }}</span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">Актив и сеть</span>
                            <span class="aml-report-value">{{ $check->requestedAssetNetworkLabel($incoming) }}</span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">Код GetBlock</span>
                            <span class="aml-report-value">{{ $check->providerCurrencyLabel() }}</span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">Сумма в криптовалюте</span>
                            <span class="aml-report-value">{{ GetBlockAmlReport::display(data_get($report, 'report.amount')) }}</span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">Фиатная сумма</span>
                            <span class="aml-report-value">
                                @if($fiat === null || $fiat === '')
                                    Нет данных
                                @else
                                    {{ GetBlockAmlReport::display($fiat) }}{{ $fiatCode ? ' '.strtoupper((string) $fiatCode) : '' }}
                                @endif
                            </span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">TXID</span>
                            <span class="aml-report-value">{{ GetBlockAmlReport::display($report['transaction'] ?? null) }}</span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">Адрес</span>
                            <span class="aml-report-value">{{ GetBlockAmlReport::display($report['address'] ?? null) }}</span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">Контрагент</span>
                            <span class="aml-report-value">{{ $check->counterpartyNameLabel() }}</span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">Тип контрагента</span>
                            <span class="aml-report-value">{{ $check->counterpartyTypeLabel() }}</span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">Дата проверки</span>
                            <span class="aml-report-value">{{ GetBlockAmlReport::display($report['resultDate'] ?? null) }}</span>
                        </div>
                        <div class="aml-report-item">
                            <span class="aml-report-label">Report hash</span>
                            <span class="aml-report-value">{{ GetBlockAmlReport::display($report['hash'] ?? $check->report_id) }}</span>
                        </div>
                    </div>

                    @if($pdf || $share)
                        <div style="display:flex;flex-wrap:wrap;gap:12px;margin-top:12px;">
                            @if($pdf)
                                <a href="{{ $pdf }}" target="_blank" rel="noopener">Открыть PDF-отчёт</a>
                            @endif
                            @if($share)
                                <a href="{{ $share }}" target="_blank" rel="noopener">Открыть отчёт GetBlock.net</a>
                            @endif
                        </div>
                    @endif

                    <div style="margin-top:16px;">
                        <div class="aml-report-label">Сигналы риска</div>
                        @if($signals === [])
                            <div class="payment-empty-note" style="margin-top:6px;">Нет данных</div>
                        @else
                            @foreach($signals as $signal)
                                <div class="aml-signal">
                                    <div>
                                        <div class="aml-signal-key">{{ $signal['key'] }}</div>
                                        <div class="aml-signal-hint">
                                            @if($signal['title'])
                                                {{ $signal['title'] }} — {{ $signal['hint'] }}
                                            @else
                                                Нет перевода для этого сигнала.
                                            @endif
                                        </div>
                                    </div>
                                    <div class="aml-signal-value is-{{ $signal['tone'] }}">{{ $signal['display'] }}</div>
                                </div>
                            @endforeach
                        @endif
                    </div>

                    @if(filled($check->error_message))
                        <div class="payment-empty-note">Ошибка: {{ $check->error_message }}</div>
                    @endif

                    <details style="margin-top:14px;">
                        <summary style="cursor:pointer;">Исходный ответ API (JSON)</summary>
                        <div style="margin-top:8px;">
                            <button
                                type="button"
                                class="filament-button filament-button-secondary"
                                onclick="navigator.clipboard.writeText(document.getElementById('{{ $jsonId }}').textContent)"
                            >
                                Скопировать JSON
                            </button>
                        </div>
                        <pre id="{{ $jsonId }}" class="aml-json">{{ GetBlockAmlReport::prettyJson($payload) }}</pre>
                    </details>
                </details>
            @endforeach
        @endif
    </div>
</div>
