<?php

declare(strict_types=1);

namespace App\Modules\Customers\Services;

use App\Core\Exceptions\DomainException;
use App\Core\Support\Clock;
use App\Modules\Customers\Domain\Customer;
use App\Modules\Customers\Domain\Phone;
use App\Modules\Customers\Repositories\CustomerRepository;

final class CustomerService
{
    public function __construct(private CustomerRepository $customers, private Clock $clock)
    {
    }

    /**
     * The customer with this phone, created on the first order. A name typed at
     * the POS fills in a customer saved without one, but never renames one.
     *
     * @throws DomainException for a phone that is not 7 to 15 digits
     */
    public function resolve(string $phone, ?string $name): Customer
    {
        $digits = Phone::normalize($phone) ?? throw new DomainException('customers.invalid_phone', [], 'customer_phone');
        $name = $name !== null && trim($name) !== '' ? trim($name) : null;

        $existing = $this->customers->findByPhone($digits);
        if ($existing !== null) {
            if ($name !== null && $existing->name === null) {
                $this->customers->setNameIfEmpty($existing->id, $name);
            }

            return $this->customers->findByPhone($digits) ?? $existing;
        }
        try {
            $id = $this->customers->create($digits, $name, $this->clock->now()->format('Y-m-d H:i:s'));
        } catch (\PDOException $e) {
            // Two tills saved the same new number at once: use the one that won.
            if ($e->getCode() !== '23000') {
                throw $e;
            }

            return $this->customers->findByPhone($digits) ?? throw $e;
        }

        return $this->customers->find($id) ?? throw new \LogicException('Customer vanished after insert.');
    }

    public function lookup(string $phone): ?Customer
    {
        $digits = Phone::normalize($phone);

        return $digits !== null ? $this->customers->findByPhone($digits) : null;
    }
}
