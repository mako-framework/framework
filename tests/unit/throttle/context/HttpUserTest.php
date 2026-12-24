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
	private const string IPV4_LOOPBACK = "ip:v4:\x7f\x00\x00\x01";
	private const string IPV6_NETWORK = "ip:v6:\x20\x01\x0d\xb8\xab\xcd\x12\x34";

	/**
	 *
	 */
	#[TestWith(['127.0.0.1', self::IPV4_LOOPBACK], 'IPv4')]
	#[TestWith(['2001:db8:abcd:1234::1', self::IPV6_NETWORK], 'IPv6')]
	#[TestWith(['2001:db8:abcd:1234:ffff:ffff:ffff:ffff', self::IPV6_NETWORK], 'Same IPv6 network')]
	#[TestWith(['2001:db8:abcd:1235::1', "ip:v6:\x20\x01\x0d\xb8\xab\xcd\x12\x35"], 'Different IPv6 network')]
	#[TestWith(['2001:0DB8:ABCD:1234:0000:0000:0000:0001', self::IPV6_NETWORK], 'Expanded IPv6')]
	#[TestWith(['::1', "ip:v6:\x00\x00\x00\x00\x00\x00\x00\x00"], 'IPv6 loopback')]
	#[TestWith(['::ffff:127.0.0.1', self::IPV4_LOOPBACK], 'IPv4-mapped IPv6')]
	#[TestWith(['::ffff:7f00:1', self::IPV4_LOOPBACK], 'Hexadecimal IPv4-mapped IPv6')]
	#[TestWith(['64:ff9b::192.0.2.1', "ip:v6:\x00\x64\xff\x9b\x00\x00\x00\x00"], 'NAT64 address')]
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
	#[TestWith(['999.0.0.1'], 'Invalid IPv4')]
	#[TestWith(['2001:db8::xyz'], 'Invalid IPv6')]
	public function testWithInvalidIpAddress(string $ip): void
	{
		$request = Mockery::mock(Request::class);

		$request->shouldReceive('getIp')->once()->andReturn($ip);

		$httpUser = new HttpUser($request);

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessageIs('Invalid IP address.');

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

		$this->assertSame(self::IPV4_LOOPBACK, $httpUser->getIdentifier());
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
