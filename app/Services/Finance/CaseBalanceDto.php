<?php

namespace App\Services\Finance;

/**
 * DTO con el saldo financiero de un expediente (Fase 7).
 *
 * Todos los campos son strings decimales formato "1234.50". El consumidor
 * (controlador o componente Inertia) los pasa al frontend tal cual; el
 * formato visual (Intl.NumberFormat) lo aplica `<MoneyAmount>` en cliente.
 */
final class CaseBalanceDto
{
    public function __construct(
        public readonly string $totalCobrado,
        public readonly string $totalProvisionadoRecibido,
        public readonly string $totalGastos,
        public readonly string $totalFacturado,
        public readonly string $totalPendiente,
        public readonly string $saldoCliente,
    ) {}

    /**
     * @return array{
     *   total_cobrado: string,
     *   total_provisionado_recibido: string,
     *   total_gastos: string,
     *   total_facturado: string,
     *   total_pendiente: string,
     *   saldo_cliente: string,
     * }
     */
    public function toArray(): array
    {
        return [
            'total_cobrado' => $this->totalCobrado,
            'total_provisionado_recibido' => $this->totalProvisionadoRecibido,
            'total_gastos' => $this->totalGastos,
            'total_facturado' => $this->totalFacturado,
            'total_pendiente' => $this->totalPendiente,
            'saldo_cliente' => $this->saldoCliente,
        ];
    }
}
