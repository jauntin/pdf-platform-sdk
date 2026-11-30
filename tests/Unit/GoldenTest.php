<?php

namespace Jauntin\PdfPlatformSdk\Tests\Unit;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Jauntin\PdfPlatformSdk\Client;
use Jauntin\PdfPlatformSdk\ClientParameters;
use Jauntin\PdfPlatformSdk\Document\CreateDocumentRequest;
use Jauntin\PdfPlatformSdk\Document\CreateDocumentRequestData;
use Jauntin\PdfPlatformSdk\Document\GetDocumentLinksRequest;
use Jauntin\PdfPlatformSdk\Document\GetDocumentLinksRequestData;
use Jauntin\PdfPlatformSdk\Document\GetDocumentRequest;
use Jauntin\PdfPlatformSdk\Document\GetDocumentRequestData;
use Jauntin\PdfPlatformSdk\Document\Module\BladeModuleData;
use Jauntin\PdfPlatformSdk\Document\Module\DataPlacement\CellDataPlacement;
use Jauntin\PdfPlatformSdk\Document\Module\DataPlacement\ImageDataPlacement;
use Jauntin\PdfPlatformSdk\Document\Module\DataPlacement\TextDataPlacement;
use Jauntin\PdfPlatformSdk\Document\Module\DocumentModuleData;
use Jauntin\PdfPlatformSdk\Document\Module\PdfModuleData;
use Jauntin\PdfPlatformSdk\Template\CreateTemplateRequest;
use Jauntin\PdfPlatformSdk\Template\CreateTemplateRequestData;
use Jauntin\PdfPlatformSdk\Template\Module\ModuleRequestData;
use Jauntin\PdfPlatformSdk\Tests\TestCase;

/**
 * Golden baseline: every public request runs through the real Client against
 * Http::fake. The wire requests and parsed responses must match
 * tests/Fixtures/golden.json byte for byte on every supported PHP/Laravel.
 * Regenerate only on an intended change: UPDATE_GOLDEN=1 vendor/bin/phpunit.
 */
class GoldenTest extends TestCase
{
    private const LOCATION = 'https://pdf.test';

    private const FIXTURE = __DIR__.'/../Fixtures/golden.json';

    public function test_wire_format_matches_golden_baseline(): void
    {
        Cache::flush();
        $document = [
            'id' => 'doc-1',
            'template_id' => 'tpl-1',
            'status' => 'completed',
            'path' => 'out/doc-1.pdf',
            'modules' => [['id' => 'm1', 'variables' => ['name' => 'Jane']]],
            'data_placements' => [['type' => 'text', 'page' => 1, 'data' => 'x', 'x' => 1.5, 'y' => 2]],
        ];
        Http::fake([
            self::LOCATION.'/oauth/token' => Http::response(['token_type' => 'Bearer', 'expires_in' => 3600, 'access_token' => 'tok-1']),
            self::LOCATION.'/api/v1/templates' => Http::response([
                'id' => 'tpl-1',
                'modules' => [['id' => 'm1', 'template_id' => 'tpl-1', 'type' => 'blade', 'data' => '<p>{{ $name }}</p>']],
            ]),
            self::LOCATION.'/api/v1/documents' => Http::response(['status' => 'pending'] + $document),
            self::LOCATION.'/api/v1/documents/doc-1/links' => Http::response(['url' => 'https://s3.test/doc-1.pdf', 'status' => 'completed']),
            self::LOCATION.'/api/v1/documents/doc-1' => Http::response($document),
        ]);

        $client = new Client(new ClientParameters([
            'location' => self::LOCATION,
            'clientId' => 'client-id',
            'clientSecret' => 'client-secret',
        ]));

        $responses = [
            'create_template' => (new CreateTemplateRequest($client))->request(new CreateTemplateRequestData([
                'id' => 'tpl-1',
                'modules' => [new ModuleRequestData(['id' => 'm1', 'type' => 'blade', 'data' => '<p>{{ $name }}</p>'])],
            ]))->toArray(),
            'create_document' => (new CreateDocumentRequest($client))->request(new CreateDocumentRequestData([
                'template_id' => 'tpl-1',
                'path' => 'out/doc-1.pdf',
                'modules' => [
                    new BladeModuleData(['id' => 'm1', 'variables' => ['name' => 'Jane', 'city' => 'Zürich']]),
                    new PdfModuleData(['id' => 'm2', 'data_placements' => [
                        new TextDataPlacement(['page' => 1, 'data' => 'Hello', 'x' => 10.0, 'y' => 20.5, 'font' => 'Helvetica', 'font_style' => 'B', 'font_size' => 12, 'color' => [0, 0, 255], 'alpha' => 0.5, 'angle' => 0.0]),
                        new CellDataPlacement(['page' => 2, 'data' => 'Cell', 'x' => 1.0, 'y' => 2.0, 'width' => 30.0, 'height' => 5.25, 'border' => 1.0, 'alignment' => 'C']),
                        new ImageDataPlacement(['page' => 1, 'data' => 'data:image/png;base64,AAAA', 'x' => 0.0, 'y' => 0.0, 'width' => 50.0, 'height' => 50.0]),
                    ]]),
                    new DocumentModuleData(['id' => 'm3', 'document' => 'doc-0', 'path' => 'in/doc-0.pdf']),
                ],
                'data_placements' => [['type' => 'text', 'page' => 1, 'data' => 'raw array placement', 'x' => 1, 'y' => 1]],
            ]))->toArray(),
            'get_document' => (new GetDocumentRequest($client))->request(new GetDocumentRequestData(['id' => 'doc-1']))->toArray(),
            'get_document_links' => (new GetDocumentLinksRequest($client))->request(new GetDocumentLinksRequestData(['id' => 'doc-1']))->toArray(),
        ];

        $actual = json_encode([
            'requests' => Http::recorded()->map(fn (array $pair) => self::wire($pair[0]))->all(),
            'responses' => $responses,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR)."\n";

        if (getenv('UPDATE_GOLDEN')) {
            file_put_contents(self::FIXTURE, $actual);
        }

        $this->assertSame(file_get_contents(self::FIXTURE), $actual);
    }

    /**
     * @return array<string, mixed>
     */
    private static function wire(HttpRequest $request): array
    {
        return [
            'method' => $request->method(),
            'url' => $request->url(),
            'accept' => $request->header('Accept'),
            'content_type' => $request->header('Content-Type'),
            'authorization' => $request->header('Authorization'),
            'body' => $request->body(),
        ];
    }
}
