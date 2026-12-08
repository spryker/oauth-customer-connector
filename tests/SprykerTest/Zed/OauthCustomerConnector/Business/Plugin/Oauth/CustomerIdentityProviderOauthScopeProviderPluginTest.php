<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace SprykerTest\Zed\OauthCustomerConnector\Business\Plugin\Oauth;

use Codeception\Test\Unit;
use Generated\Shared\Transfer\OauthScopeRequestTransfer;
use Generated\Shared\Transfer\OauthScopeTransfer;
use Spryker\Zed\OauthCustomerConnector\Communication\Plugin\Oauth\CustomerIdentityProviderOauthScopeProviderPlugin;
use Spryker\Zed\OauthCustomerConnector\OauthCustomerConnectorConfig;

/**
 * Auto-generated group annotations
 *
 * @group SprykerTest
 * @group Zed
 * @group OauthCustomerConnector
 * @group Business
 * @group Plugin
 * @group Oauth
 * @group CustomerIdentityProviderOauthScopeProviderPluginTest
 * Add your own group annotations below this line
 */
class CustomerIdentityProviderOauthScopeProviderPluginTest extends Unit
{
    protected const string SCOPE_CUSTOMER_IMPERSONATION = 'customer_impersonation';

    protected const string GLUE_STOREFRONT_API_APPLICATION = 'GLUE_STOREFRONT_API_APPLICATION';

    /**
     * @return array<string, array{string, string|null, bool}>
     */
    public static function grantTypeDataProvider(): array
    {
        return [
            'identity provider grant from the Storefront API' => [OauthCustomerConnectorConfig::GRANT_TYPE_IDENTITY_PROVIDER, static::GLUE_STOREFRONT_API_APPLICATION, true],
            'identity provider grant from the Backend API' => [OauthCustomerConnectorConfig::GRANT_TYPE_IDENTITY_PROVIDER, 'GLUE_BACKEND_API_APPLICATION', false],
            'identity provider grant without application' => [OauthCustomerConnectorConfig::GRANT_TYPE_IDENTITY_PROVIDER, null, false],
            'password grant' => [OauthCustomerConnectorConfig::GRANT_TYPE_PASSWORD, static::GLUE_STOREFRONT_API_APPLICATION, false],
            'customer impersonation grant' => [OauthCustomerConnectorConfig::GRANT_TYPE_CUSTOMER_IMPERSONATION, static::GLUE_STOREFRONT_API_APPLICATION, false],
        ];
    }

    /**
     * @dataProvider grantTypeDataProvider
     */
    public function testGivenAGrantTypeAndApplicationWhenCheckingAcceptanceThenOnlyTheIdentityProviderGrantFromTheStorefrontApiIsAccepted(
        string $grantType,
        ?string $requestApplication,
        bool $expectedIsAccepted
    ): void {
        // Act
        $isAccepted = (new CustomerIdentityProviderOauthScopeProviderPlugin())->accept(
            (new OauthScopeRequestTransfer())->setGrantType($grantType)->setRequestApplication($requestApplication),
        );

        // Assert
        $this->assertSame($expectedIsAccepted, $isAccepted);
    }

    public function testWhenGettingScopesThenTheCustomerScopeIsReturnedWithoutTheImpersonationScope(): void
    {
        // Act
        $oauthScopeTransfers = (new CustomerIdentityProviderOauthScopeProviderPlugin())->getScopes(
            (new OauthScopeRequestTransfer())->setGrantType(OauthCustomerConnectorConfig::GRANT_TYPE_IDENTITY_PROVIDER),
        );

        // Assert
        $scopeIdentifiers = array_map(
            static fn (OauthScopeTransfer $oauthScopeTransfer): ?string => $oauthScopeTransfer->getIdentifier(),
            $oauthScopeTransfers,
        );
        $this->assertContains(OauthCustomerConnectorConfig::SCOPE_CUSTOMER, $scopeIdentifiers);
        $this->assertNotContains(static::SCOPE_CUSTOMER_IMPERSONATION, $scopeIdentifiers);
    }
}
