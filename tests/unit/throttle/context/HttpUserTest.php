<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\tests\unit\throttle\context;

use mako\gatekeeper\entities\user\UserEntityInterface;
use mako\gatekeeper\Gatekeeper;
use mako\http\Request;
use mako\tests\TestCase;
use mako\throttle\context\HttpUser;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use UnexpectedValueException;

#[Group('unit')]
class HttpUserTest extends TestCase
{
	/**
	 *
	 */
	#[TestWith(['127.0.0.1', 'ip:127.0.0.1'], 'IPv4')]
	#[TestWith(['2001:db8:abcd:1234::1', 'ip:2001:db8:abcd:1234::/64'], 'IPv6')]
	#[TestWith(['2001:db8:abcd:1234:ffff:ffff:ffff:ffff', 'ip:2001:db8:abcd:1234::/64'], 'Same IPv6 network')]
	#[TestWith(['2001:db8:abcd:1235::1', 'ip:2001:db8:abcd:1235::/64'], 'Different IPv6 network')]
	#[TestWith(['2001:0DB8:ABCD:1234:0000:0000:0000:0001', 'ip:2001:db8:abcd:1234::/64'], 'Expanded IPv6')]
	#[TestWith(['::1', 'ip:::/64'], 'IPv6 loopback')]
	#[TestWith(['::ffff:127.0.0.1', 'ip:127.0.0.1'], 'IPv4-mapped IPv6')]
	#[TestWith(['::ffff:7f00:1', 'ip:127.0.0.1'], 'Hexadecimal IPv4-mapped IPv6')]
	#[TestWith(['64:ff9b::192.0.2.1', 'ip:64:ff9b::/64'], 'NAT64 address')]
	#[TestWith([null, 'ip:unknown'], 'Missing IP')]
	public function testWithNoGatekeeper(?string $ip, string $expected): void
	{
		$request = Mockery::mock(Request::class);

		$request->shouldReceive('getIp')->once()->andReturn($ip);

		$httpUser = new HttpUser($request);

		$this->assertSame($expected, $httpUser->getIdentifier());
	}

	/**
	 *
	 */
	public function testWithInvalidIPv6Address(): void
	{
		$request = Mockery::mock(Request::class);

		$request->shouldReceive('getIp')->once()->andReturn('2001:db8::xyz');

		$httpUser = new HttpUser($request);

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessageIs('Invalid IPv6 address.');

		$httpUser->getIdentifier();
	}

	/**
	 *
	 */
	public function testWithGatekeeperWithNoUser(): void
	{
		$request = Mockery::mock(Request::class);

		$gatekeeper = Mockery::mock(Gatekeeper::class);

		$gatekeeper->shouldReceive('isLoggedIn')->once()->andReturn(false);

		$request->shouldReceive('getIp')->once()->andReturn('127.0.0.1');

		$httpUser = new HttpUser($request, $gatekeeper);

		$this->assertSame('ip:127.0.0.1', $httpUser->getIdentifier());
	}

	/**
	 *
	 */
	public function testWithGatekeeperWithUser(): void
	{
		$request = Mockery::mock(Request::class);

		$gatekeeper = Mockery::mock(Gatekeeper::class);

		$user = Mockery::mock(UserEntityInterface::class);

		$user->shouldReceive('getId')->once()->andReturn(42);

		$gatekeeper->shouldReceive('isLoggedIn')->once()->andReturn(true);

		$gatekeeper->shouldReceive('getUser')->once()->andReturn($user);

		$httpUser = new HttpUser($request, $gatekeeper);

		$this->assertSame('user:42', $httpUser->getIdentifier());
	}
}
