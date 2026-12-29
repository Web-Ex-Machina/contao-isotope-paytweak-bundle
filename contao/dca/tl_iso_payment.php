<?php

declare(strict_types=1);

use Doctrine\DBAL\Types\Types;

/*
 * Paytweak payment ("debug" = Paytweak sandbox with the dev keys)
 */
$GLOBALS['TL_DCA']['tl_iso_payment']['palettes']['paytweak'] = '{type_legend},type,name,label;{note_legend:hide},note;{checkout_legend},processing_status,paid_status,failed_status;{config_legend},shipping_modules,rule;{config_paytweak_legend},paytweak_key_public,paytweak_key_private,paytweak_key_public_dev,paytweak_key_private_dev,paytweak_scenario;{price_legend:hide},price,tax_class;{enabled_legend},enabled,debug';

foreach (['paytweak_key_public', 'paytweak_key_private', 'paytweak_key_public_dev', 'paytweak_key_private_dev'] as $field) {
    $GLOBALS['TL_DCA']['tl_iso_payment']['fields'][$field] = [
        'exclude' => true,
        'inputType' => 'text',
        'eval' => ['maxlength' => 255, 'decodeEntities' => true, 'preserveTags' => true, 'tl_class' => 'w50'],
        'sql' => ['type' => Types::STRING, 'length' => 512, 'default' => ''],
    ];
}

$GLOBALS['TL_DCA']['tl_iso_payment']['fields']['paytweak_scenario'] = [
    'exclude' => true,
    'inputType' => 'text',
    'eval' => ['maxlength' => 255, 'tl_class' => 'w50'],
    'sql' => ['type' => Types::STRING, 'length' => 255, 'default' => ''],
];
