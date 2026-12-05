<?php

declare(strict_types=1);

namespace App\Modules\Shifts\Services;

use App\Core\Database\Connection;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Support\Clock;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Shifts\Domain\Shift;
use App\Modules\Shifts\Repositories\ShiftRepository;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Terminals\Domain\Device;
use App\Modules\Terminals\Repositories\RegisterRepository;
use App\Modules\Users\Domain\User;

/**
 * Cash drawer sessions. A device linked to a register sells only while that
 * register has an open shift; the close is "blind": the cashier counts the
 * drawer without seeing the expected amount, and the difference is recorded.
 */
final class ShiftService
{
    public const MAX_AMOUNT_MINOR = 100_000_000;

    public function __construct(
        private ShiftRepository $shifts,
        private RegisterRepository $registers,
        private TenantContext $tenant,
        private AuditLogger $audit,
        private Connection $db,
        private Clock $clock,
    ) {
    }

    /** The open shift on the device's register, or null if the device has none. */
    public function currentFor(?Device $device): ?Shift
    {
        return $device?->registerId !== null ? $this->shifts->openOnRegister($device->registerId) : null;
    }

    /**
     * The shift a sale on this device belongs to. Devices without a register
     * (a single browser at a small counter) sell without shifts.
     *
     * @throws DomainException when the device's register has no open shift
     */
    public function forSale(?Device $device): ?int
    {
        if ($device?->registerId === null) {
            return null;
        }

        return $this->shifts->openOnRegister($device->registerId)->id
            ?? throw new DomainException('shifts.required');
    }

    public function open(Device $device, User $by, int $floatMinor): Shift
    {
        $register = $device->registerId !== null ? $this->registers->find($device->registerId) : null;
        if ($register === null || ! $register->isActive) {
            throw new DomainException('shifts.no_register');
        }
        $this->assertAmount($floatMinor, true, 'opening_float');

        $now = $this->clock->now();
        try {
            $id = $this->db->transaction(function () use ($register, $by, $floatMinor, $now): int {
                $id = $this->shifts->open($register->id, $this->tenant->restaurant()->businessDate($now), $by->id, $now->format('Y-m-d H:i:s'), $floatMinor);
                $this->audit->log('shift.opened', 'shift', $id, ['register' => $register->name, 'float' => $floatMinor]);

                return $id;
            });
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new DomainException('shifts.already_open');
            }
            throw $e;
        }

        return $this->shifts->find($id) ?? throw new \LogicException('Shift vanished after insert.');
    }

    public function moveCash(int $shiftId, User $by, string $type, int $amountMinor, string $reason): void
    {
        if (! in_array($type, ['in', 'out'], true)) {
            throw new DomainException('shifts.invalid_movement');
        }
        $this->assertAmount($amountMinor, false, 'amount');

        $this->db->transaction(function () use ($shiftId, $by, $type, $amountMinor, $reason): void {
            $shift = $this->openShift($shiftId);
            if ($type === 'out' && $amountMinor > $this->shifts->totals($shift)->expectedCash()) {
                throw new DomainException('shifts.not_enough_cash', [], 'amount');
            }
            $id = $this->shifts->addMovement($shift->id, $type, $amountMinor, $reason, $by->id, $this->clock->now()->format('Y-m-d H:i:s'));
            $this->audit->log('shift.cash_' . $type, 'shift', $shift->id, ['movement' => $id, 'amount' => $amountMinor, 'reason' => $reason]);
        });
    }

    public function close(int $shiftId, User $by, int $countedMinor, ?string $note): Shift
    {
        $this->assertAmount($countedMinor, true, 'counted_cash');

        $this->db->transaction(function () use ($shiftId, $by, $countedMinor, $note): void {
            $shift = $this->openShift($shiftId);
            $expected = $this->shifts->totals($shift)->expectedCash();
            if (! $this->shifts->close($shift->id, $by->id, $this->clock->now()->format('Y-m-d H:i:s'), $expected, $countedMinor, $note)) {
                throw new DomainException('shifts.already_closed');
            }
            $this->audit->log('shift.closed', 'shift', $shift->id, [
                'expected' => $expected,
                'counted' => $countedMinor,
                'difference' => $countedMinor - $expected,
            ]);
        });

        return $this->shifts->find($shiftId) ?? throw new NotFoundException();
    }

    public function find(int $id): Shift
    {
        return $this->shifts->find($id) ?? throw new NotFoundException();
    }

    /** Locks the shift row so concurrent cash moves and the close see one another. */
    private function openShift(int $id): Shift
    {
        if (! $this->shifts->lock($id)) {
            throw new NotFoundException();
        }
        $shift = $this->shifts->find($id) ?? throw new NotFoundException();
        if (! $shift->isOpen()) {
            throw new DomainException('shifts.already_closed');
        }

        return $shift;
    }

    private function assertAmount(int $minor, bool $allowZero, string $field): void
    {
        if ($minor < ($allowZero ? 0 : 1) || $minor > self::MAX_AMOUNT_MINOR) {
            throw new DomainException('shifts.invalid_amount', [], $field);
        }
    }
}
