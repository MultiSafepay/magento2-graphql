<?php
/**
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is provided with Magento in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 *
 * Copyright © 2022 MultiSafepay, Inc. All rights reserved.
 * See DISCLAIMER.md for disclaimer details.
 *
 */

declare(strict_types=1);

namespace MultiSafepay\ConnectGraphQl\Model\Resolver;

use Exception;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;
use MultiSafepay\ConnectCore\CustomerData\PaymentRequest;
use MultiSafepay\ConnectCore\Logger\Logger;
use MultiSafepay\ConnectCore\Util\ApiTokenUtil;

class PaymentComponentData implements ResolverInterface
{
    /**
     * @var CheckoutSession
     */
    private $checkoutSession;

    /**
     * @var GetCartForUser
     */
    private $getCartForUser;

    /**
     * @var PaymentRequest
     */
    private $paymentRequest;

    /**
     * @var ApiTokenUtil
     */
    private $apiTokenUtil;

    /**
     * @var Logger
     */
    private $logger;

    /**
     * @param CheckoutSession $checkoutSession
     * @param GetCartForUser $getCartForUser
     * @param PaymentRequest $paymentRequest
     * @param ApiTokenUtil $apiTokenUtil
     * @param Logger $logger
     */
    public function __construct(
        CheckoutSession $checkoutSession,
        GetCartForUser $getCartForUser,
        PaymentRequest $paymentRequest,
        ApiTokenUtil $apiTokenUtil,
        Logger $logger
    ) {
        $this->checkoutSession = $checkoutSession;
        $this->getCartForUser = $getCartForUser;
        $this->paymentRequest = $paymentRequest;
        $this->apiTokenUtil = $apiTokenUtil;
        $this->logger = $logger;
    }

    /**
     * @param Field $field
     * @param $context
     * @param ResolveInfo $info
     * @param array|null $value
     * @param array|null $args
     *
     * @return array
     *
     * @throws LocalizedException
     * @throws NoSuchEntityException
     * @throws GraphQlInputException
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): array
    {
        if (empty($args['cart_id'])) {
            throw new GraphQlInputException(__('Required parameter "cart_id" is missing'));
        }

        // Validates that the cart belongs to the caller (guest cart for guests, own cart for customers)
        // and to the current store, before touching the checkout session.
        $cart = $this->getCartForUser->execute(
            (string)$args['cart_id'],
            $context->getUserId(),
            (int)$context->getExtensionAttributes()->getStore()->getId()
        );

        $this->checkoutSession->setQuoteId($cart->getId());

        $result = $this->paymentRequest->getSectionData();

        // The API token is only needed by the Payment Component, so only request it when one is enabled
        if (!empty($result['paymentComponentConfig'])) {
            try {
                $tokenData = $this->apiTokenUtil->getApiTokenFromCache($this->checkoutSession->getQuote());
                $result['apiToken'] = $tokenData['apiToken'] ?? null;
                $result['apiTokenLifeTime'] = $tokenData['lifeTime'] ?? null;
            } catch (Exception $exception) {
                $this->logger->logExceptionForApiToken($exception);
            }
        }

        return $result;
    }
}
