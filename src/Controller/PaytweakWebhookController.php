<?php

declare(strict_types=1);

namespace ContaoIsotopePaytweakBundle\Controller;

use Contao\CoreBundle\Controller\AbstractController;
use ContaoIsotopePaytweakBundle\Checkout\Payment\PaytweakPayment;
use Isotope\CoreBundle\Model\OrderTransactionModel;
use Isotope\CoreBundle\ProductCollection\Order\Order;
use Isotope\CoreBundle\ProductCollection\OrderTransaction\OrderTransactionHandler;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Callback URL to set in the Paytweak dashboard.
 *
 * Notices are not signed, so nothing in the payload is trusted: the payment
 * is checked against the Paytweak API before the order is marked paid.
 */
#[AsController]
#[Route(
    path: '/_paytweak/webhook',
    name: 'contao_isotope_paytweak_webhook',
    defaults: ['_scope' => 'frontend', '_token_check' => false],
    methods: ['GET', 'POST'],
)]
#[WithMonologChannel('isotope.payment.paytweak')]
class PaytweakWebhookController extends AbstractController
{
    public function __construct(
        private readonly OrderTransactionHandler $orderTransactionHandler,
        private readonly LoggerInterface|null $logger = null,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $this->initializeContaoFramework();

        $payload = $this->getPayload($request);

        // Paytweak also sends EMAIL, SMS, CLICK… notices
        if ('PAYMENT' !== ($payload['notice'] ?? null)) {
            return new Response();
        }

        $orderId = (string) ($payload['order_id'] ?? '');
        $transactionModel = '' !== $orderId ? OrderTransactionModel::findByUniqid($orderId) : null;

        $handled = $this->orderTransactionHandler->handleEvent(
            $transactionModel,
            $payload,
            function (Order $order, OrderTransactionModel $transactionModel) use ($payload): void {
                $payment = $order->getPaymentMethod();

                if (!$payment instanceof PaytweakPayment) {
                    $this->logger?->error('Paytweak webhook: order '.$order->getId().' is not paid with Paytweak');

                    return;
                }

                $payment->handleNotification($order, $transactionModel, $payload);
            },
        );

        if (!$handled) {
            $this->logger?->error('Paytweak webhook: unknown order_id "'.$orderId.'"');
        }

        return new Response();
    }

    /**
     * Paytweak pushes JSON, or form data / query string depending on the account settings.
     */
    private function getPayload(Request $request): array
    {
        $json = json_decode($request->getContent(), true);

        if (\is_array($json)) {
            return $json;
        }

        return $request->request->all() ?: $request->query->all();
    }
}
