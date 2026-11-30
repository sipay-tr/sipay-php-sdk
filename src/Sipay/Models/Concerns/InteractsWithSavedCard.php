<?php

declare(strict_types=1);

namespace Sipay\Models\Concerns;

use Sipay\Utils\HashKey;

trait InteractsWithSavedCard
{
    public function setSavedCard($cardToken, $customerNumber, $customerEmail, $customerPhone, $customerName): self
    {
        $this->cardToken = HashKey::trimValue($cardToken);
        $this->customerNumber = HashKey::trimValue($customerNumber);
        $this->customerEmail = $customerEmail;
        $this->customerPhone = $customerPhone;
        $this->customerName = $customerName;

        return $this;
    }
}
