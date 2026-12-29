<?php

declare(strict_types=1);

namespace ContaoIsotopePaytweakBundle\Checkout\Payment;

use Contao\Model;
use ContaoIsotopePaytweakBundle\Paytweak\Credentials;
use ContaoIsotopePaytweakBundle\Security\KeyEncryption;
use Isotope\CoreBundle\Checkout\Payment\AbstractPayment;
use Isotope\CoreBundle\Checkout\Payment\AbstractPaymentFactory;
use Isotope\CoreBundle\Model\PaymentModel;
use Isotope\CoreBundle\Store\Context\StoreContext;

/**
 * @extends AbstractPaymentFactory<PaytweakPayment>
 */
class PaytweakPaymentFactory extends AbstractPaymentFactory
{
    #[\Override]
    public static function getSubscribedServices(): array
    {
        return [
            ...parent::getSubscribedServices(),
            KeyEncryption::class,
        ];
    }

    /**
     * @param PaymentModel $model
     */
    protected function doCreate(Model $model, StoreContext $context): AbstractPayment
    {
        $encryption = $this->get(KeyEncryption::class);
        $row = $model->row();

        // Isotope "debug" setting = Paytweak sandbox (api.paytweak.dev + dev keys)
        $dev = (bool) $model->debug;

        return new PaytweakPayment(
            (int) $model->id,
            new Credentials(
                $encryption->decrypt((string) ($dev ? ($row['paytweak_key_public_dev'] ?? '') : ($row['paytweak_key_public'] ?? ''))),
                $encryption->decrypt((string) ($dev ? ($row['paytweak_key_private_dev'] ?? '') : ($row['paytweak_key_private'] ?? ''))),
                $dev,
            ),
            (string) ($row['paytweak_scenario'] ?? ''),
            (string) $model->processing_status,
            (string) $model->failed_status,
            (string) $model->paid_status,
            $context,
        );
    }
}
