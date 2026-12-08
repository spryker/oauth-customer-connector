<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\OauthCustomerConnector\Communication\Plugin\Oauth;

use Generated\Shared\Transfer\OauthUserTransfer;
use Spryker\Zed\Kernel\Communication\AbstractPlugin;
use Spryker\Zed\OauthCustomerConnector\OauthCustomerConnectorConfig;
use Spryker\Zed\OauthExtension\Dependency\Plugin\OauthUserProviderPluginInterface;

/**
 * Builds the customer for a token of the `identity_provider` grant. The grant checks the identity provider code itself
 * and passes only the resource owner it proved, so this plugin does not check a proof of its own.
 *
 * @method \Spryker\Zed\OauthCustomerConnector\Business\OauthCustomerConnectorBusinessFactory getBusinessFactory()
 * @method \Spryker\Zed\OauthCustomerConnector\Business\OauthCustomerConnectorFacadeInterface getFacade()
 * @method \Spryker\Zed\OauthCustomerConnector\OauthCustomerConnectorConfig getConfig()
 */
class CustomerIdentityProviderOauthUserProviderPlugin extends AbstractPlugin implements OauthUserProviderPluginInterface
{
    /**
     * {@inheritDoc}
     * - Returns true if the `identity_provider` grant type is provided.
     *
     * @api
     */
    public function accept(OauthUserTransfer $oauthUserTransfer): bool
    {
        return $oauthUserTransfer->getGrantType() === OauthCustomerConnectorConfig::GRANT_TYPE_IDENTITY_PROVIDER;
    }

    /**
     * {@inheritDoc}
     * - Resolves the customer of `OauthUserTransfer.resourceOwner` with `CustomerFacadeInterface::resolveCustomer()`, which:
     *   - executes {@link \Spryker\Zed\CustomerExtension\Dependency\Plugin\OauthCustomerAuthenticationStrategyPluginInterface} plugin stack until an applicable plugin returns a customer;
     *   - executes {@link \Spryker\Zed\CustomerExtension\Dependency\Plugin\OauthCustomerPostResolvePluginInterface} plugin stack for the resolved customer;
     *   - executes {@link \Spryker\Zed\CustomerExtension\Dependency\Plugin\OauthCustomerRestrictionPluginInterface} plugin stack to check whether the customer may sign in.
     * - Returns `isSuccess=false` when there is no resource owner, no customer is resolved or the customer is restricted.
     * - Executes {@link \Spryker\Zed\OauthCustomerConnectorExtension\Dependency\Plugin\OauthCustomerIdentifierExpanderPluginInterface} plugin stack to expand the customer identifier.
     *
     * @api
     */
    public function getUser(OauthUserTransfer $oauthUserTransfer): OauthUserTransfer
    {
        return $this->getBusinessFactory()
            ->createCustomerProvider()
            ->getCustomerIdentityProviderOauthUser($oauthUserTransfer);
    }
}
