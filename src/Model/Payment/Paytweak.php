<?php

declare(strict_types=1);

namespace ContaoIsotopePaytweakBundle\Model\Payment;

use Contao\CoreBundle\Exception\RedirectResponseException;
use Contao\FrontendTemplate;
use Contao\Module;
use Contao\System;
use ContaoIsotopePaytweakBundle\Paytweak\WrapperOverride;
use Exception;
use Haste\Input\Input;
use Isotope\Interfaces\IsotopePostsale;
use Isotope\Interfaces\IsotopeProductCollection;
use Isotope\Model\Address;
use Isotope\Model\Payment;
use Isotope\Model\Payment\Postsale;
use Isotope\Model\ProductCollection\Order;
use Symfony\Component\HttpFoundation\Request;

/**
 * TODO:
 *
 * - Documentation
 * - Add translations into template files
 * - Extract as many logic as possible
 * - Module can use member address as well so need to handle that behaviour too
 * - Unit tests
 * - Add log system depending on the payment mode & log level
 */
class Paytweak extends Postsale implements IsotopePostsale
{
    protected $order;
    protected $module;
    protected $amount;
    protected $payment;
    protected $member;
    protected $billingAddress;
    protected $shippingAddress;
    protected $wrapper;
    protected $strFormTemplate = 'mod_wem_iso_paytweak_payment_form';

    public const LOGCATEGORY = 'PAYTWEAK';

    /**
     * Return the Paytweak payment form.
     *
     * @param IsotopeProductCollection
     * @param Module
     *
     * @return string
     */
    public function checkoutForm(IsotopeProductCollection $objOrder, Module $objModule)
    {
        $this->getVars($objOrder, $objModule);

        $objTemplate = new FrontendTemplate($this->strFormTemplate);
        $objTemplate->order = $this->order;
        $objTemplate->member = $this->member;
        $objTemplate->amount = $this->amount;

        $this->wrapper = $this->getWrapper();
        $this->wrapper->api_connect();

        $r = (array) json_decode($this->wrapper->get_message());
        if ('OK' !== $r['code']) {
            $objTemplate->error = true;
            $objTemplate->message = $r['message'];

            return $objTemplate->parse();
        }

        $data = [
            'order_id' => $this->order->getId().'_'.time(),
            'amount' => $this->amount,
            'firstname' => $this->billingAddress->firstname,
            'lastname' => $this->billingAddress->lastname,
            'email' => $this->billingAddress->email,
            'billing_address' => $this->getBillingAddressAsJson(),
            'cart' => $this->getCartAsJson(),
        ];

        $data['scenario'] = '1';

        if('DEV' !== $this->payment->paytweak_mode && $this->payment->paytweak_scenario){
            $data['scenario'] = $this->payment->paytweak_scenario;
        }

        $this->wrapper->api_post_method("links", $data);
        $r = (array) json_decode($this->wrapper->get_message());

        if ('OK' === $r['code']) {
            $objTemplate->url = $r['url'];
            $objTemplate->qrcode = $r['qrcode'];
            $objTemplate->order_id = $r['order_id'];
        } else {
            $objTemplate->error = true;
            $objTemplate->message = $r['message'];
        }

        $objTemplate->response = $r;

        return $objTemplate->parse();
    }

    /**
     * Retrieve the Order with Paytweak request
     * 
     * @return Order
     */
    public function getPostsaleOrder()
    {
        // Filter requests from Paytweak, we only want PAYMENT requests
        $args = $this->getBodyFromRequest();
        if (!\is_array($args) || 'PAYMENT' !== ($args['notice'] ?? null)) {
            return null;
        }

        // Retrieve order ID
        $orderID = explode('_',$args['order_id'])[0];
        $this->addLog(sprintf('CGI 0: CGI callback for order %s', $orderID));

        // Break if we cannot look for order
        if (!$orderID) {
            $this->addLog('CGI Error: Order not found');
            return null;
        }

        return Order::findByPk($orderID);
    }

    /**
     * Process payment on checkout page.
     * @param   IsotopeProductCollection    The order being places
     * @param   Module                      The checkout module instance
     * 
     * @return  mixed (Response or nothing)
     */
    public function processPostsale(IsotopeProductCollection $objOrder)
    {
        try {
            $this->addLog('CGI 0: Starting Paytweak Postsale with Order ' . $objOrder->id);
            $this->getVars($objOrder);
            $args = $this->getBodyFromRequest();

            if ($this->order->isCheckoutComplete()) {
                $this->addLog('CGI 1: Order ' . $this->order->getId() . ' already checked out, notification ignored');

                return;
            }

            // Refused payment: keep the order open so the customer can retry
            if (!$this->isPaymentOk()) {
                $this->addLog('CGI 1: Payment KO with status - ' . ($args['status'] ?? '') . ' and reason - ' . ($args['reason'] ?? ''));

                return;
            }

            // The notification is not signed, so ask Paytweak for the real status
            if (!$this->isPaymentConfirmedByApi((string) $args['order_id'])) {
                throw new Exception('Payment for order_id ' . $args['order_id'] . ' not confirmed by Paytweak API');
            }

            $this->addLog('CGI 1: Payment OK with transaction_id - ' . ($args['transaction_id'] ?? ''));

            if ($this->order->checkout()) {
                $this->order->setDatePaid(time());
                $this->order->updateOrderStatus($this->new_order_status);
                $this->addLog('CGI 2: Order marked as checked out with new status: ' . $this->new_order_status);
            } else {
                throw new Exception('Something went wrong when checking out order with valid payment');
            }
        } catch(Exception $e) {
            $this->addLog('CGI error: ' . $e->getMessage());
        }
    }

    /**
     * Format & return order amount
     * 
     * @return double
     */
    protected function getAmount()
    {
        return number_format(floatval($this->order->getTotal()), 2, ".", "");
    }

    /**
     * Format Billing address as Json
     * 
     * @return string
     */
    protected function getBillingAddressAsJson()
    {
        return json_encode([
            'address' => $this->billingAddress->street_1,
            'additional_information' => $this->billingAddress->street_2,
            'zip_code' => $this->billingAddress->postal,
            'city' => $this->billingAddress->city,
            'country' => strtoupper($this->billingAddress->country),
        ]);
    }

    /**
     * Format Shipping address as Json
     * 
     * @return string
     */
    protected function getShippingAddressAsJson()
    {
        return json_encode([
            'address' => $this->shippingAddress->street_1,
            'additional_information' => $this->shippingAddress->street_2,
            'zip_code' => $this->shippingAddress->postal,
            'city' => $this->shippingAddress->city,
            'country' => strtoupper($this->shippingAddress->country),
        ]);
    }

    /**
     * Format Order items as Json
     * 
     * @return string
     */
    protected function getCartAsJson()
    {
        $arrItems = $this->order->getItems();

        if (!$arrItems || empty($arrItems)) {
            throw new Exception('Cart is empty');
        }

        $arrCart = [];

        foreach($arrItems as $i) {
            $arrCart[] = [
                'id' => $i->sku,
                'description' => $i->name,
                'amount' => $i->price,
                'quantity' => $i->quantity,
            ];
        }

        return json_encode($arrCart);
    }
    
    /**
     * Retrieve order document reference
     * 
     * @return string
     */
    protected function getReference()
    {
        return $this->order->getDocumentNumber();
    }

    /**
     * Retrieve and format various vars from the order
     * 
     * @param  IsotopeProductCollection $objOrder
     * @param  Module|null              $objModule
     */
    protected function getVars(IsotopeProductCollection $objOrder, Module $objModule = null): void
    {
        $this->order = $objOrder;
        $this->module = $objModule;
        $this->billingAddress = $objOrder->getRelated('billing_address_id');
        $this->shippingAddress = $objOrder->getRelated('shipping_address_id');
        $this->amount = $this->getAmount();
        $this->payment = $this->order->getRelated('payment_id');
        $this->member = $this->order->getRelated('member');
        $this->reference = $this->getReference();
    }

    /**
     * Check if payment is valid from request
     * 
     * @return boolean
     */
    protected function isPaymentOk()
    {
        $args = $this->getBodyFromRequest();
        return 5 === (int) ($args['status'] ?? 0) || 9 === (int) ($args['status'] ?? 0);
    }

    /**
     * Ask Paytweak API if the link for this order_id is paid with the order amount
     *
     * @param  string $orderId Paytweak order_id (Isotope ID + timestamp)
     *
     * @return boolean
     */
    protected function isPaymentConfirmedByApi(string $orderId): bool
    {
        // order_id must belong to the order we are processing
        if ((string) $this->order->getId() !== explode('_', $orderId)[0]) {
            $this->addLog('CGI check: order_id ' . $orderId . ' does not match order ' . $this->order->getId());

            return false;
        }

        $this->wrapper = $this->getWrapper();
        $this->wrapper->api_connect();

        $r = (array) json_decode($this->wrapper->get_message(), true);
        if ('OK' !== ($r['code'] ?? null)) {
            $this->addLog('CGI check: API connection failed - ' . ($r['message'] ?? ''));

            return false;
        }

        $this->wrapper->api_get_method('links', ['order_id' => $orderId]);
        $links = (array) json_decode($this->wrapper->get_message(), true);

        foreach ($links as $link) {
            if (!\is_array($link) || ($link['order_id'] ?? null) !== $orderId) {
                continue;
            }

            $paidAmount = $link['payment_info']['paid_amount'] ?? null;

            if ('1' === (string) ($link['paid'] ?? '')
                && null !== $paidAmount
                && abs((float) $paidAmount - (float) $this->amount) < 0.01
            ) {
                return true;
            }

            $this->addLog('CGI check: link ' . ($link['id'] ?? '') . ' not paid or wrong amount (' . $paidAmount . ' / ' . $this->amount . ')');
        }

        return false;
    }

    /**
     * Return the Symfony Request object of the current request.
     *
     * @return Request
     */
    private function getRequest(): Request
    {
        return System::getContainer()->get('request_stack')->getCurrentRequest();
    }

    /**
     * Return request body as array
     * 
     * @return Array
     */
    private function getBodyFromRequest()
    {
        $body = json_decode($this->getRequest()->getContent(), true);

        return \is_array($body) ? $body : [];
    }

    /**
     * Log system
     */
    private function addLog($msg): void
    {
        // use debug_backtrace() to retrieve the last method
        System::log($msg, __METHOD__, self::LOGCATEGORY);
    }

    /**
     * Retrieve Paytweak PHP Wrapper
     * 
     * @return Wrapper
     */
    private function getWrapper()
    {
        // Retrieve Encyption service
        $encryptionService = System::getContainer()->get('plenta.encryption');

        $isDev = 'DEV' === $this->payment->paytweak_mode;

        // Retrieve Paytweak Wrapper
        return new WrapperOverride(
            $encryptionService->decrypt($isDev ? $this->payment->paytweak_key_public_dev : $this->payment->paytweak_key_public),
            $encryptionService->decrypt($isDev ? $this->payment->paytweak_key_private_dev : $this->payment->paytweak_key_private),
            $this->payment->paytweak_mode
        );
    }
}
