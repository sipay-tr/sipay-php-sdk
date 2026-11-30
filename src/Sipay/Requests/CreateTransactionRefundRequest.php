<?php

declare(strict_types=1);

namespace Sipay\Requests;

use Sipay\Exceptions\InvalidArgumentException;
use Sipay\JsonBuilder;
use Sipay\RequestPayload;
use Sipay\Requests\Concerns\InteractsHashKey;
use Sipay\Requests\Contracts\WithHashKey;
use Sipay\RequestStringBuilder;
use Sipay\Utils\HashKey;

class CreateTransactionRefundRequest extends RequestPayload implements WithHashKey
{
    use InteractsHashKey;

    private $invoiceId;

    private $amount;

    private $appId;

    private $appSecret;

    private $refundTransactionId;

    private $refundWebHookKey;

    public function getInvoiceId()
    {
        return $this->invoiceId;
    }

    public function setInvoiceId($invoiceId)
    {
        $this->invoiceId = HashKey::trimValue($invoiceId);

        return $this;
    }

    public function getAmount()
    {
        return $this->amount;
    }

    public function setAmount($amount)
    {
        $this->amount = $amount;

        return $this;
    }

    public function getRefundTransactionId()
    {
        return $this->refundTransactionId;
    }

    public function setRefundTransactionId($refundTransactionId)
    {
        $this->refundTransactionId = $refundTransactionId;

        return $this;
    }

    public function getRefundWebHookKey()
    {
        return $this->refundWebHookKey;
    }

    public function setRefundWebHookKey($refundWebHookKey)
    {
        $this->refundWebHookKey = $refundWebHookKey;

        return $this;
    }

    /**
     * Hash v2 signs the amount exactly as it is sent, so it is sent as the same string.
     *
     * The amount is required: the API rejects a refund without one. An amount of 0 is refused
     * here, because the API treats "0" like an empty amount and refunds the remaining balance
     * of the sale.
     *
     * @throws InvalidArgumentException when the amount is not a number greater than 0
     */
    protected function getSignedAmount(): ?string
    {
        $amount = HashKey::formatAmount($this->getAmount());

        if ($amount === null) {
            return null;
        }

        // Checked on the string that is sent, so a tiny float that is written as "0" fails too.
        if (!is_numeric($amount) || (float)$amount <= 0) {
            throw new InvalidArgumentException('The refund amount must be greater than 0.');
        }

        return $amount;
    }

    public function generateHashKeyParts(): array
    {
        return  [
            $this->getSignedAmount(),
            $this->getInvoiceId(),
            $this->getMerchantKey(),
        ];
    }

    public function getJsonObject()
    {
        return JsonBuilder::create()
            ->add("invoice_id", $this->getInvoiceId())
            ->add("amount", $this->getSignedAmount())
            ->add("app_id", $this->getApiKey())
            ->add("app_secret", $this->getApiSecret())
            ->add("merchant_key", $this->getMerchantKey())
            ->add("hash_key", $this->getHashKey())
            ->add("refund_transaction_id", $this->getRefundTransactionId())
            ->add("refund_web_hook_key", $this->getRefundWebHookKey())
            ->getObject();
    }

    public function toPKIRequestString()
    {
        return RequestStringBuilder::create()
            ->append("invoice_id", $this->getInvoiceId())
            ->append("amount", $this->getSignedAmount())
            ->append("app_id", $this->getApiKey())
            ->append("app_secret", $this->getApiSecret())
            ->append("merchant_key", $this->getMerchantKey())
            ->append("hash_key", $this->getHashKey())
            ->append("refund_transaction_id", $this->getRefundTransactionId())
            ->append("refund_web_hook_key", $this->getRefundWebHookKey())
            ->getRequestString();
    }
}
