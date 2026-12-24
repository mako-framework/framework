<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\throttle\context;

use mako\gatekeeper\Gatekeeper;
use mako\http\Request;
use Override;
use UnexpectedValueException;

use function inet_ntop;
use function inet_pton;
use function str_contains;
use function str_repeat;
use function str_starts_with;
use function substr;

/**
 * HTTP user context.
 */
class HttpUser implements ContextInterface
{
	/**
	 * Cached IP-based identifier.
	 */
	protected ?string $ipIdentifier = null;

	/**
	 * Constructor.
	 */
	public function __construct(
		protected Request $request,
		protected ?Gatekeeper $gatekeeper = null
	) {
	}

	/**
	 * Returns the IP-based identifier.
	 */
	protected function getIpIdentifier(): string
	{
		$ip = $this->request->getIp();

		if ($ip === null) {
			return 'ip:unknown';
		}

		if (!str_contains($ip, ':')) {
			return 'ip:' . $ip;
		}

		$packed = inet_pton($ip);

		if ($packed === false) {
			throw new UnexpectedValueException('Invalid IPv6 address.');
		}

		// Treat IPv4-mapped IPv6 addresses as IPv4.

		if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
			return 'ip:' . inet_ntop(substr($packed, 12));
		}

		// Group IPv6 addresses by /64 so rotating privacy addresses share a rate limit.

		return 'ip:' . inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	public function getIdentifier(): string
	{
		if ($this->gatekeeper !== null && $this->gatekeeper->isLoggedIn()) {
			return 'user:' . (string) $this->gatekeeper->getUser()->getId();
		}

		return $this->ipIdentifier ??= $this->getIpIdentifier();
	}
}
