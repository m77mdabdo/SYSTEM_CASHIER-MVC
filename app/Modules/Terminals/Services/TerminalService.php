<?php

declare(strict_types=1);

namespace App\Modules\Terminals\Services;

use App\Core\Database\Connection;
use App\Core\Exceptions\NotFoundException;
use App\Core\Http\Cookie;
use App\Core\Http\Request;
use App\Core\I18n\Translator;
use App\Core\Support\Clock;
use App\Core\Validation\ValidationException;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Auth\Services\Auth;
use App\Modules\Terminals\Domain\Device;
use App\Modules\Terminals\Domain\Register;
use App\Modules\Terminals\Repositories\DeviceRepository;
use App\Modules\Terminals\Repositories\RegisterRepository;

/**
 * Registers (cash drawers) and paired devices.
 *
 * Pairing hands the browser a random 256-bit token in an HttpOnly cookie;
 * only its SHA-256 is stored, so a database leak cannot be replayed as a
 * device. Revoking a device takes effect on its next request.
 */
final class TerminalService
{
    public const COOKIE = 'pos_device';
    public const COOKIE_DAYS = 400;
    /** Avoid a write on every request: last_seen_at is refreshed at most this often. */
    public const TOUCH_EVERY = 300;

    public function __construct(
        private RegisterRepository $registers,
        private DeviceRepository $devices,
        private AuditLogger $audit,
        private Auth $auth,
        private Connection $db,
        private Clock $clock,
        private Translator $translator,
    ) {
    }

    public function createRegister(string $name): int
    {
        $this->ensureUniqueRegister($name, null);

        return $this->db->transaction(function () use ($name): int {
            $id = $this->registers->create($name);
            $this->audit->log('register.created', 'register', $id, ['name' => $name]);

            return $id;
        });
    }

    public function updateRegister(int $id, string $name, bool $active): void
    {
        $this->findRegister($id);
        $this->ensureUniqueRegister($name, $id);
        $this->registers->update($id, $name, $active);
        $this->audit->log('register.updated', 'register', $id, ['name' => $name, 'is_active' => (int) $active]);
    }

    public function findRegister(int $id): Register
    {
        return $this->registers->find($id) ?? throw new NotFoundException();
    }

    /**
     * Pair the requesting browser. Returns the cookie the response must set.
     */
    public function pair(Request $request, string $name, ?int $registerId): Cookie
    {
        $registerId = $this->activeRegisterId($registerId);
        $token = bin2hex(random_bytes(32));
        $now = $this->now();

        $id = $this->db->transaction(function () use ($name, $registerId, $token, $now): int {
            $id = $this->devices->create($name, $registerId, self::hash($token), $this->auth->userOrFail()->id, $now);
            $this->audit->log('device.paired', 'device', $id, ['name' => $name, 'register_id' => $registerId]);

            return $id;
        });

        return new Cookie(
            self::COOKIE,
            $id . '.' . $token,
            $this->clock->now()->getTimestamp() + self::COOKIE_DAYS * 86400,
            '/',
            $request->isSecure(),
            true,
            'Lax',
        );
    }

    public function updateDevice(int $id, string $name, ?int $registerId): void
    {
        $this->findDevice($id);
        $registerId = $this->activeRegisterId($registerId);
        $this->devices->update($id, $name, $registerId);
        $this->audit->log('device.updated', 'device', $id, ['name' => $name, 'register_id' => $registerId]);
    }

    public function revoke(int $id): void
    {
        $device = $this->findDevice($id);
        $this->devices->revoke($id, $this->now());
        $this->audit->log('device.revoked', 'device', $id, ['name' => $device->name]);
    }

    public function findDevice(int $id): Device
    {
        return $this->devices->find($id) ?? throw new NotFoundException();
    }

    /**
     * The paired device behind this request, if its cookie is valid. Works
     * before sign-in: the device, not a user, identifies the restaurant.
     */
    public function current(Request $request): ?Device
    {
        $value = (string) $request->cookie(self::COOKIE);
        if (preg_match('/^(\d{1,10})\.([0-9a-f]{64})$/', $value, $m) !== 1) {
            return null;
        }

        $device = $this->devices->findByTokenHash(self::hash($m[2]));
        if ($device === null || $device->id !== (int) $m[1]) {
            return null;
        }

        $seen = $device->lastSeenAt !== null ? strtotime($device->lastSeenAt . ' UTC') : 0;
        if ($this->clock->now()->getTimestamp() - (int) $seen >= self::TOUCH_EVERY) {
            $this->devices->touch($device->id, $this->now());
        }

        return $device;
    }

    private function activeRegisterId(?int $registerId): ?int
    {
        if ($registerId === null) {
            return null;
        }
        $register = $this->registers->find($registerId);
        if ($register === null || ! $register->isActive) {
            throw ValidationException::withMessage('register_id', $this->translator->get('terminals.register_unavailable'));
        }

        return $register->id;
    }

    private function ensureUniqueRegister(string $name, ?int $exceptId): void
    {
        if ($this->registers->nameTaken($name, $exceptId)) {
            throw ValidationException::withMessage('name', $this->translator->get('terminals.register_name_taken'), ['name' => $name]);
        }
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
