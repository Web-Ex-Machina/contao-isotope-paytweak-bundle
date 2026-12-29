<?php

declare(strict_types=1);

namespace ContaoIsotopePaytweakBundle\Checkout\Payment;

use ContaoIsotopePaytweakBundle\Paytweak\Credentials;
use ContaoIsotopePaytweakBundle\Paytweak\PaytweakClient;
use ContaoIsotopePaytweakBundle\Paytweak\PaytweakException;
use Isotope\CoreBundle\Checkout\Payment\AbstractPayment;
use Isotope\CoreBundle\DependencyInjection\Attribute\AsPayment;
use Isotope\CoreBundle\HttpFoundation\PaymentResult;
use Isotope\CoreBundle\Model\OrderTransactionModel;
use Isotope\CoreBundle\ProductCollection\Order\Order;
use Isotope\CoreBundle\Store\Context\StoreContext;
use Isotope\CoreBundle\Store\OrderManager;
use Isotope\CoreBundle\Twig\TemplateMarkup;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Paytweak "PayByLink" payment: the customer is redirected to a Paytweak link,
 * the order is marked paid by the webhook once the API confirms the payment.
 */
#[AsPayment(type: 'paytweak', factory: PaytweakPaymentFactory::class)]
#[WithMonologChannel('isotope.payment.paytweak')]
class PaytweakPayment extends AbstractPayment implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * Paytweak statuses: 5 = authorized, 9 = processed.
     */
    public const PAID_STATUSES = [5, 9];

    public function __construct(
        int $id,
        private readonly Credentials $credentials,
        private readonly string $scenario,
        private readonly string $processingStatus,
        private readonly string $failedStatus,
        private readonly string $paidStatus,
        StoreContext $context,
    ) {
        parent::__construct($id, $context);
    }

    #[\Override]
    public static function getSubscribedServices(): array
    {
        return [
            ...parent::getSubscribedServices(),
            PaytweakClient::class,
            TranslatorInterface::class,
        ];
    }

    public function getCredentials(): Credentials
    {
        return $this->credentials;
    }

    public function hasError(): bool
    {
        return !$this->credentials->isComplete();
    }

    public function review(): TemplateMarkup|null
    {
        return null;
    }

    public function process(Order $order, OrderTransactionModel $transactionModel, string $returnUrl, string $errorUrl): PaymentResult
    {
        $address = $order->getBillingAddress();

        // The transaction uniqid is unique per payment attempt
        $data = [
            'order_id' => $transactionModel->uniqid,
            'amount' => number_format($this->getOrderTotal($order), 2, '.', ''),
            'cur' => $order->getContext()->getCurrency()->getCode(),
            'lng' => strtoupper(substr($order->getContext()->getLocale(), 0, 2)),
            'freetext' => (string) $order->getDocumentNumber(),
            'firstname' => mb_substr((string) $address?->firstname, 0, 40),
            'lastname' => mb_substr((string) $address?->lastname, 0, 50),
            'email' => (string) $address?->email,
            'cart' => json_encode($this->getCart($order)),
        ];

        if ($address?->street_1 && $address->postal && $address->city) {
            $data['billing_address'] = json_encode([
                'address' => $address->street_1,
                'additional_information' => (string) $address->street_2,
                'zip_code' => $address->postal,
                'city' => $address->city,
                'country' => strtoupper((string) $address->country),
            ]);
        }

        // Scenarios are only used in production
        if (!$this->credentials->dev && '' !== $this->scenario) {
            $data['scenario'] = $this->scenario;
        }

        try {
            $link = $this->get(PaytweakClient::class)->createLink($this->credentials, $data);
        } catch (PaytweakException $e) {
            $this->log('error', 'Paytweak: link creation failed for order '.$order->getId().' ('.$e->getMessage().')');

            return new PaymentResult($this->getErrorMessage($e), success: false);
        }

        $this->updateTransactionStatus($order->getId(), $this->processingStatus);

        return new PaymentResult(redirect: (string) $link['url']);
    }

    /**
     * Customer is back: the order is only marked paid if the API confirms it.
     */
    public function finalize(Order $order, OrderTransactionModel $transactionModel, Request $request): PaymentResult
    {
        if (!$transactionModel->status) {
            $this->confirmPayment($order, $transactionModel);
        }

        return new PaymentResult();
    }

    public function failed(Order $order, OrderTransactionModel $transactionModel, Request $request): PaymentResult
    {
        if (!$transactionModel->status) {
            $transactionModel->status = 'cancelled';
            $transactionModel->save();

            $this->updateTransactionStatus($order->getId(), $this->failedStatus);
        }

        return new PaymentResult();
    }

    /**
     * Handles a PAYMENT notice from the webhook.
     */
    public function handleNotification(Order $order, OrderTransactionModel $transactionModel, array $payload): void
    {
        if ($transactionModel->status) {
            $this->log('info', 'Paytweak: transaction '.$transactionModel->uniqid.' already '.$transactionModel->status.', notice ignored');

            return;
        }

        $status = (int) ($payload['status'] ?? 0);

        // Refused payment: keep the transaction open, the customer can retry
        if (!\in_array($status, self::PAID_STATUSES, true)) {
            $this->log('info', 'Paytweak: payment KO for order '.$order->getId().' (status '.$status.', reason '.($payload['reason'] ?? '').')');

            return;
        }

        if (!$this->confirmPayment($order, $transactionModel)) {
            $this->log('error', 'Paytweak: payment for order '.$order->getId().' not confirmed by the API');
        }
    }

    /**
     * Asks the API if the link is paid with the order total, then marks the order paid.
     */
    private function confirmPayment(Order $order, OrderTransactionModel $transactionModel): bool
    {
        try {
            $paid = $this->get(PaytweakClient::class)->isLinkPaid($this->credentials, $transactionModel->uniqid, $this->getOrderTotal($order));
        } catch (PaytweakException $e) {
            $this->log('error', 'Paytweak: payment check failed for order '.$order->getId().' ('.$e->getMessage().')');

            return false;
        }

        if (!$paid) {
            return false;
        }

        $transactionModel->status = 'paid';
        $transactionModel->completed = time();
        $transactionModel->save();

        $this->get(OrderManager::class)->updateOrder($order->getId(), [
            'transaction_status' => $this->paidStatus,
            'date_paid' => time(),
        ]);

        $this->log('info', 'Paytweak: order '.$order->getId().' paid');

        return true;
    }

    private function getOrderTotal(Order $order): float
    {
        return $order->getTotal()?->getTotalPrice() ?? 0.0;
    }

    private function getCart(Order $order): array
    {
        $cart = [];

        foreach ($order->getLineItems() as $item) {
            $cart[] = [
                'id' => (string) ($item->getSku() ?: $item->getId()),
                'description' => $item->getLabel(),
                'amount' => $item->getPrice()?->getUnitPrice() ?? 0.0,
                'quantity' => $item->getQuantity(),
            ];
        }

        return $cart;
    }

    private function getErrorMessage(PaytweakException $e): string
    {
        $translator = $this->get(TranslatorInterface::class);
        $key = 'WEMPAYTWEAK.ERR.'.$e->apiCode.'.description';
        $message = null !== $e->apiCode ? $translator->trans($key, [], 'contao_default') : $key;

        return $message !== $key ? $message : $translator->trans('WEMPAYTWEAK.ERR.default', [], 'contao_default');
    }

    private function log(string $level, string $message): void
    {
        $this->logger?->log($level, $message);
    }
}
