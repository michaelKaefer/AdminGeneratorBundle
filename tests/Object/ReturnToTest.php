<?php

namespace MichaelKaefer\AdminGeneratorBundle\Tests\Object;

use MichaelKaefer\AdminGeneratorBundle\Object\ReturnTo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class ReturnToTest extends TestCase
{
    public function testParametersOnListPage(): void
    {
        $request = Request::create('/admin/developer?page=2');
        $request->attributes->set('_route', 'admin_generator_list');

        $this->assertSame(['returnTo' => '/admin/developer?page=2'], $this->createReturnTo($request)->parameters());
    }

    public function testNoParametersOnOtherPages(): void
    {
        $request = Request::create('/admin/developer/edit');
        $request->attributes->set('_route', 'admin_generator_edit');

        $this->assertSame([], $this->createReturnTo($request)->parameters());
        $this->assertSame([], new ReturnTo(new RequestStack())->parameters());
    }

    #[DataProvider('provideReturnTo')]
    public function testGet(string $returnTo, ?string $expected): void
    {
        $request = Request::create('/admin/developer/edit', 'GET', ['returnTo' => $returnTo]);

        $this->assertSame($expected, new ReturnTo(new RequestStack())->get($request));
    }

    /**
     * @return iterable<array{string, ?string}>
     */
    public static function provideReturnTo(): iterable
    {
        yield ['/admin/developer?page=2&filter[name]=a', '/admin/developer?page=2&filter[name]=a'];
        yield ['', null];
        yield ['//evil.example', null];
        yield ['/\\evil.example', null];
        yield ['https://evil.example/', null];
        yield ['javascript:alert(1)', null];
        yield ["/admin\nLocation: x", null];
    }

    private function createReturnTo(Request $request): ReturnTo
    {
        $requestStack = new RequestStack();
        $requestStack->push($request);

        return new ReturnTo($requestStack);
    }
}
