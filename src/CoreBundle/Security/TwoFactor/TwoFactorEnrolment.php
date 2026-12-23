<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Security\TwoFactor;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Keeps the secret of an unconfirmed enrolment in the session until the first valid code.
 */
final readonly class TwoFactorEnrolment
{
    private const string SESSION_KEY = 'two_factor_enrolment_secret';

    private const int QR_CODE_SIZE = 220;

    public function __construct(
        private TotpAuthenticator $authenticator,
        private SecretCipher $cipher,
    ) {}

    public function getSecret(SessionInterface $session, Account $account): string
    {
        $encryptedSecret = $session->get(self::SESSION_KEY);
        $secret = is_string($encryptedSecret) ? $this->cipher->decrypt($encryptedSecret, $account->requireId()) : null;
        if ($secret !== null) {
            return $secret;
        }

        $secret = $this->authenticator->generateSecret();
        $session->set(self::SESSION_KEY, $this->cipher->encrypt($secret, $account->requireId()));

        return $secret;
    }

    public function clear(SessionInterface $session): void
    {
        $session->remove(self::SESSION_KEY);
    }

    public function createQrCode(#[SensitiveParameter] string $secret, Account $account): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(self::QR_CODE_SIZE), new SvgImageBackEnd()));

        return 'data:image/svg+xml;base64,' . base64_encode(
            $writer->writeString($this->authenticator->getProvisioningUri($secret, $account->getUsername()))
        );
    }
}
