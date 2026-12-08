<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace SprykerTest\Zed\OauthCustomerConnector\Business\Plugin\Oauth;

use ArrayObject;
use Codeception\Stub;
use Codeception\Test\Unit;
use Generated\Shared\Transfer\CustomerIdentifierTransfer;
use Generated\Shared\Transfer\CustomerTransfer;
use Generated\Shared\Transfer\OauthCustomerRestrictionResponseTransfer;
use Generated\Shared\Transfer\OauthUserTransfer;
use Generated\Shared\Transfer\ResourceOwnerTransfer;
use Spryker\Zed\Customer\Communication\Plugin\Customer\AcceptOnlyOauthCustomerAuthenticationStrategyPlugin;
use Spryker\Zed\Customer\Communication\Plugin\Customer\CreateCustomerOauthCustomerAuthenticationStrategyPlugin;
use Spryker\Zed\Customer\CustomerDependencyProvider;
use Spryker\Zed\CustomerExtension\Dependency\Plugin\OauthCustomerPostResolvePluginInterface;
use Spryker\Zed\CustomerExtension\Dependency\Plugin\OauthCustomerRestrictionPluginInterface;
use Spryker\Zed\OauthCustomerConnector\Communication\Plugin\Oauth\CustomerIdentityProviderOauthUserProviderPlugin;
use Spryker\Zed\OauthCustomerConnector\OauthCustomerConnectorConfig;
use Spryker\Zed\OauthCustomerConnector\OauthCustomerConnectorDependencyProvider;
use Spryker\Zed\OauthCustomerConnectorExtension\Dependency\Plugin\OauthCustomerIdentifierExpanderPluginInterface;
use SprykerTest\Zed\OauthCustomerConnector\OauthCustomerConnectorBusinessTester;

/**
 * Runs the real Customer resolver with the Customer strategy plugins; the KnpU identity plugins are covered in SecurityOauthKnpu.
 *
 * Auto-generated group annotations
 *
 * @group SprykerTest
 * @group Zed
 * @group OauthCustomerConnector
 * @group Business
 * @group Plugin
 * @group Oauth
 * @group CustomerIdentityProviderOauthUserProviderPluginTest
 * Add your own group annotations below this line
 */
class CustomerIdentityProviderOauthUserProviderPluginTest extends Unit
{
    protected const string IDENTITY_PROVIDER = 'sso_api_keycloak';

    protected const string EXTERNAL_ID = 'keycloak-user-1';

    protected const string UNKNOWN_EMAIL = 'unknown-sso-customer@example.com';

    protected const string EXPANDED_CUSTOMER_REFERENCE = 'expanded-customer-reference';

    protected OauthCustomerConnectorBusinessTester $tester;

    protected function _before(): void
    {
        parent::_before();

        $this->tester->getContainer()->set('locale', 'de_DE');
        $this->haveCustomerStrategyPlugins([new AcceptOnlyOauthCustomerAuthenticationStrategyPlugin()]);
        $this->tester->setDependency(CustomerDependencyProvider::PLUGINS_OAUTH_CUSTOMER_POST_RESOLVE, []);
        $this->tester->setDependency(CustomerDependencyProvider::PLUGINS_OAUTH_CUSTOMER_RESTRICTION, []);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function grantTypeDataProvider(): array
    {
        return [
            'identity provider grant' => [OauthCustomerConnectorConfig::GRANT_TYPE_IDENTITY_PROVIDER, true],
            'password grant' => [OauthCustomerConnectorConfig::GRANT_TYPE_PASSWORD, false],
            'customer impersonation grant' => [OauthCustomerConnectorConfig::GRANT_TYPE_CUSTOMER_IMPERSONATION, false],
        ];
    }

    /**
     * @dataProvider grantTypeDataProvider
     */
    public function testGivenAGrantTypeWhenCheckingAcceptanceThenOnlyTheIdentityProviderGrantIsAccepted(string $grantType, bool $expectedIsAccepted): void
    {
        // Act
        $isAccepted = (new CustomerIdentityProviderOauthUserProviderPlugin())->accept((new OauthUserTransfer())->setGrantType($grantType));

        // Assert
        $this->assertSame($expectedIsAccepted, $isAccepted);
    }

    public function testGivenTheResourceOwnerOfAKnownEmailWhenGettingUserThenTheCustomerIdentifierIsReturned(): void
    {
        // Arrange
        $customerTransfer = $this->tester->haveCustomer();

        // Act
        $oauthUserTransfer = $this->getUser($this->createResourceOwnerTransfer($customerTransfer->getEmailOrFail()));

        // Assert
        $this->assertTrue($oauthUserTransfer->getIsSuccess());
        $customerIdentifier = json_decode((string)$oauthUserTransfer->getUserIdentifier(), true);
        $this->assertSame($customerTransfer->getCustomerReference(), $customerIdentifier['customer_reference']);
        $this->assertSame($customerTransfer->getIdCustomer(), $customerIdentifier['id_customer']);
    }

    public function testGivenAnAcceptOnlyStackAndAnUnknownEmailWhenGettingUserThenNoUserIsReturned(): void
    {
        // Act
        $oauthUserTransfer = $this->getUser($this->createResourceOwnerTransfer(static::UNKNOWN_EMAIL));

        // Assert
        $this->assertFalse($oauthUserTransfer->getIsSuccess());
        $this->assertNull($oauthUserTransfer->getUserIdentifier());
    }

    public function testGivenACreateStackAndAnUnknownEmailWhenGettingUserThenANewCustomerIsReturned(): void
    {
        // Arrange
        $this->haveCustomerStrategyPlugins([new CreateCustomerOauthCustomerAuthenticationStrategyPlugin()]);

        // Act
        $oauthUserTransfer = $this->getUser($this->createResourceOwnerTransfer(static::UNKNOWN_EMAIL));

        // Assert
        $this->assertTrue($oauthUserTransfer->getIsSuccess());
        $customerIdentifier = json_decode((string)$oauthUserTransfer->getUserIdentifier(), true);
        $this->assertNotEmpty($customerIdentifier['customer_reference']);
        $this->assertTrue($this->tester->getLocator()->customer()->facade()->hasEmail(static::UNKNOWN_EMAIL));
    }

    public function testGivenAKnownEmailWhenGettingUserThenThePostResolvePluginsGetTheCustomerAndTheResourceOwner(): void
    {
        // Arrange
        $customerTransfer = $this->tester->haveCustomer();
        $resourceOwnerTransfer = $this->createResourceOwnerTransfer($customerTransfer->getEmailOrFail());
        $postResolveCalls = new ArrayObject();
        $this->tester->setDependency(CustomerDependencyProvider::PLUGINS_OAUTH_CUSTOMER_POST_RESOLVE, [
            $this->createRecordingPostResolvePlugin($postResolveCalls),
        ]);

        // Act
        $this->getUser($resourceOwnerTransfer);

        // Assert
        $this->assertCount(1, $postResolveCalls);
        $this->assertSame($customerTransfer->getIdCustomer(), $postResolveCalls[0][0]->getIdCustomer());
        $this->assertSame(static::EXTERNAL_ID, $postResolveCalls[0][1]->getId());
    }

    public function testGivenARestrictedCustomerWhenGettingUserThenNoUserIsReturned(): void
    {
        // Arrange
        $customerTransfer = $this->tester->haveCustomer();
        $this->tester->setDependency(CustomerDependencyProvider::PLUGINS_OAUTH_CUSTOMER_RESTRICTION, [
            Stub::makeEmpty(OauthCustomerRestrictionPluginInterface::class, [
                'isRestricted' => (new OauthCustomerRestrictionResponseTransfer())->setIsRestricted(true),
            ]),
        ]);

        // Act
        $oauthUserTransfer = $this->getUser($this->createResourceOwnerTransfer($customerTransfer->getEmailOrFail()));

        // Assert
        $this->assertFalse($oauthUserTransfer->getIsSuccess());
        $this->assertNull($oauthUserTransfer->getUserIdentifier());
    }

    public function testGivenAResourceOwnerWithoutEmailWhenGettingUserThenNoUserIsReturned(): void
    {
        // Act
        $oauthUserTransfer = $this->getUser((new ResourceOwnerTransfer())->setProvider(static::IDENTITY_PROVIDER)->setId(static::EXTERNAL_ID));

        // Assert
        $this->assertFalse($oauthUserTransfer->getIsSuccess());
        $this->assertNull($oauthUserTransfer->getUserIdentifier());
    }

    public function testGivenNoResourceOwnerWhenGettingUserThenNoUserIsReturned(): void
    {
        // Act
        $oauthUserTransfer = (new CustomerIdentityProviderOauthUserProviderPlugin())->getUser(
            (new OauthUserTransfer())->setGrantType(OauthCustomerConnectorConfig::GRANT_TYPE_IDENTITY_PROVIDER),
        );

        // Assert
        $this->assertFalse($oauthUserTransfer->getIsSuccess());
        $this->assertNull($oauthUserTransfer->getUserIdentifier());
    }

    public function testGivenAnIdentifierExpanderWhenGettingUserThenTheSubjectHasTheExpandedIdentifier(): void
    {
        // Arrange
        $customerTransfer = $this->tester->haveCustomer();
        $this->tester->setDependency(OauthCustomerConnectorDependencyProvider::PLUGINS_OAUTH_CUSTOMER_IDENTIFIER_EXPANDER, [
            Stub::makeEmpty(OauthCustomerIdentifierExpanderPluginInterface::class, [
                'expandCustomerIdentifier' => static fn (CustomerIdentifierTransfer $customerIdentifierTransfer): CustomerIdentifierTransfer => $customerIdentifierTransfer
                    ->setCustomerReference(static::EXPANDED_CUSTOMER_REFERENCE),
            ]),
        ]);

        // Act
        $oauthUserTransfer = $this->getUser($this->createResourceOwnerTransfer($customerTransfer->getEmailOrFail()));

        // Assert
        $customerIdentifier = json_decode((string)$oauthUserTransfer->getUserIdentifier(), true);
        $this->assertSame(static::EXPANDED_CUSTOMER_REFERENCE, $customerIdentifier['customer_reference']);
        $this->assertSame($customerTransfer->getIdCustomer(), $customerIdentifier['id_customer']);
    }

    /**
     * @param list<\Spryker\Zed\CustomerExtension\Dependency\Plugin\OauthCustomerAuthenticationStrategyPluginInterface> $oauthCustomerAuthenticationStrategyPlugins
     */
    protected function haveCustomerStrategyPlugins(array $oauthCustomerAuthenticationStrategyPlugins): void
    {
        $this->tester->setDependency(CustomerDependencyProvider::PLUGINS_OAUTH_CUSTOMER_AUTHENTICATION_STRATEGY, $oauthCustomerAuthenticationStrategyPlugins);
    }

    /**
     * @param \ArrayObject<int, array{\Generated\Shared\Transfer\CustomerTransfer, \Generated\Shared\Transfer\ResourceOwnerTransfer}> $postResolveCalls
     */
    protected function createRecordingPostResolvePlugin(ArrayObject $postResolveCalls): OauthCustomerPostResolvePluginInterface
    {
        return new class ($postResolveCalls) implements OauthCustomerPostResolvePluginInterface {
            /**
             * @param \ArrayObject<int, array{\Generated\Shared\Transfer\CustomerTransfer, \Generated\Shared\Transfer\ResourceOwnerTransfer}> $postResolveCalls
             */
            public function __construct(protected ArrayObject $postResolveCalls)
            {
            }

            public function postResolve(CustomerTransfer $customerTransfer, ResourceOwnerTransfer $resourceOwnerTransfer): void
            {
                $this->postResolveCalls->append([$customerTransfer, $resourceOwnerTransfer]);
            }
        };
    }

    protected function getUser(ResourceOwnerTransfer $resourceOwnerTransfer): OauthUserTransfer
    {
        return (new CustomerIdentityProviderOauthUserProviderPlugin())->getUser(
            (new OauthUserTransfer())
                ->setGrantType(OauthCustomerConnectorConfig::GRANT_TYPE_IDENTITY_PROVIDER)
                ->setResourceOwner($resourceOwnerTransfer),
        );
    }

    protected function createResourceOwnerTransfer(string $email): ResourceOwnerTransfer
    {
        return (new ResourceOwnerTransfer())
            ->setProvider(static::IDENTITY_PROVIDER)
            ->setId(static::EXTERNAL_ID)
            ->setEmail($email);
    }
}
