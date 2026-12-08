<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace Spryker\Zed\OauthCustomerConnector\Business\Model;

use Generated\Shared\Transfer\CustomerCriteriaTransfer;
use Generated\Shared\Transfer\CustomerIdentifierTransfer;
use Generated\Shared\Transfer\CustomerTransfer;
use Generated\Shared\Transfer\OauthCustomerResolveRequestTransfer;
use Generated\Shared\Transfer\OauthCustomerResolveResponseTransfer;
use Generated\Shared\Transfer\OauthUserTransfer;
use Generated\Shared\Transfer\ResourceOwnerTransfer;
use Spryker\Shared\Log\LoggerTrait;
use Spryker\Zed\OauthCustomerConnector\Dependency\Facade\OauthCustomerConnectorToCustomerFacadeInterface;
use Spryker\Zed\OauthCustomerConnector\Dependency\Service\OauthCustomerConnectorToUtilEncodingServiceInterface;

class CustomerProvider implements CustomerProviderInterface
{
    use LoggerTrait;

    /**
     * @var \Spryker\Zed\OauthCustomerConnector\Dependency\Facade\OauthCustomerConnectorToCustomerFacadeInterface
     */
    protected $customerFacade;

    /**
     * @var \Spryker\Zed\OauthCustomerConnector\Dependency\Service\OauthCustomerConnectorToUtilEncodingServiceInterface
     */
    protected $utilEncodingService;

    /**
     * @var array<\Spryker\Zed\OauthCustomerConnectorExtension\Dependency\Plugin\OauthCustomerIdentifierExpanderPluginInterface>
     */
    protected $oauthCustomerIdentifierExpanderPlugins;

    /**
     * @param \Spryker\Zed\OauthCustomerConnector\Dependency\Facade\OauthCustomerConnectorToCustomerFacadeInterface $customerFacade
     * @param \Spryker\Zed\OauthCustomerConnector\Dependency\Service\OauthCustomerConnectorToUtilEncodingServiceInterface $utilEncodingService
     * @param array<\Spryker\Zed\OauthCustomerConnectorExtension\Dependency\Plugin\OauthCustomerIdentifierExpanderPluginInterface> $oauthCustomerIdentifierExpanderPlugins
     */
    public function __construct(
        OauthCustomerConnectorToCustomerFacadeInterface $customerFacade,
        OauthCustomerConnectorToUtilEncodingServiceInterface $utilEncodingService,
        array $oauthCustomerIdentifierExpanderPlugins
    ) {
        $this->customerFacade = $customerFacade;
        $this->utilEncodingService = $utilEncodingService;
        $this->oauthCustomerIdentifierExpanderPlugins = $oauthCustomerIdentifierExpanderPlugins;
    }

    public function getCustomerOauthUser(OauthUserTransfer $oauthUserTransfer): OauthUserTransfer
    {
        $customerTransfer = (new CustomerTransfer())
            ->setEmail($oauthUserTransfer->getUsername())
            ->setPassword($oauthUserTransfer->getPassword());

        $oauthUserTransfer->setIsSuccess(false);

        $isAuthorized = $this->customerFacade->tryAuthorizeCustomerByEmailAndPassword($customerTransfer);

        if (!$isAuthorized) {
            return $oauthUserTransfer;
        }

        $customerTransfer = $this->customerFacade->getCustomer($customerTransfer);

        $customerIdentifierTransfer = $this->executeOauthCustomerIdentifierExpanderPlugins($customerTransfer);

        return $oauthUserTransfer
            ->setUserIdentifier($this->utilEncodingService->encodeJson($customerIdentifierTransfer->toArray()))
            ->setIsSuccess(true);
    }

    public function getCustomerImpersonationOauthUser(OauthUserTransfer $oauthUserTransfer): OauthUserTransfer
    {
        $oauthUserTransfer->setIsSuccess(false);

        if (!$oauthUserTransfer->getCustomerReference()) {
            return $oauthUserTransfer;
        }

        $customerCriteriaTransfer = (new CustomerCriteriaTransfer())
            ->setCustomerReference($oauthUserTransfer->getCustomerReference())
            ->setWithExpanders(true);

        $customerResponseTransfer = $this->customerFacade->getCustomerByCriteria($customerCriteriaTransfer);

        if (!$customerResponseTransfer->getIsSuccess()) {
            return $oauthUserTransfer;
        }

        $customerIdentifierTransfer = $this->executeOauthCustomerIdentifierExpanderPlugins(
            $customerResponseTransfer->getCustomerTransfer(),
        );

        return $oauthUserTransfer
            ->setUserIdentifier($this->utilEncodingService->encodeJson($customerIdentifierTransfer->toArray()))
            ->setIsSuccess(true);
    }

    public function getCustomerIdentityProviderOauthUser(OauthUserTransfer $oauthUserTransfer): OauthUserTransfer
    {
        $oauthUserTransfer->setIsSuccess(false);
        $resourceOwnerTransfer = $oauthUserTransfer->getResourceOwner();

        if ($resourceOwnerTransfer === null) {
            return $oauthUserTransfer;
        }

        $oauthCustomerResolveResponseTransfer = $this->customerFacade->resolveCustomer(
            (new OauthCustomerResolveRequestTransfer())->setResourceOwner($resourceOwnerTransfer),
        );
        $customerTransfer = $oauthCustomerResolveResponseTransfer->getCustomer();

        if (!$oauthCustomerResolveResponseTransfer->getIsSuccessful() || $customerTransfer === null) {
            $this->logUnresolvedCustomer($resourceOwnerTransfer, $oauthCustomerResolveResponseTransfer);

            return $oauthUserTransfer;
        }

        $customerIdentifierTransfer = $this->executeOauthCustomerIdentifierExpanderPlugins($customerTransfer);

        return $oauthUserTransfer
            ->setUserIdentifier($this->utilEncodingService->encodeJson($customerIdentifierTransfer->toArray()))
            ->setIsSuccess(true);
    }

    protected function logUnresolvedCustomer(
        ResourceOwnerTransfer $resourceOwnerTransfer,
        OauthCustomerResolveResponseTransfer $oauthCustomerResolveResponseTransfer
    ): void {
        $messages = [];

        foreach ($oauthCustomerResolveResponseTransfer->getMessages() as $messageTransfer) {
            $messages[] = (string)$messageTransfer->getValue();
        }

        if ($messages === []) {
            $this->getLogger()->warning(sprintf('No customer was resolved for identity provider "%s".', $resourceOwnerTransfer->getProvider()));

            return;
        }

        $this->getLogger()->warning(sprintf(
            'The customer resolved for identity provider "%s" is restricted from signing in: %s',
            $resourceOwnerTransfer->getProvider(),
            implode('; ', $messages),
        ));
    }

    protected function executeOauthCustomerIdentifierExpanderPlugins(CustomerTransfer $customerTransfer): CustomerIdentifierTransfer
    {
        $customerIdentifierTransfer = (new CustomerIdentifierTransfer())
            ->setCustomerReference($customerTransfer->getCustomerReference())
            ->setIdCustomer($customerTransfer->getIdCustomer());

        foreach ($this->oauthCustomerIdentifierExpanderPlugins as $oauthCustomerIdentifierExpanderPlugin) {
            $customerIdentifierTransfer = $oauthCustomerIdentifierExpanderPlugin
                ->expandCustomerIdentifier($customerIdentifierTransfer, $customerTransfer);
        }

        return $customerIdentifierTransfer;
    }
}
