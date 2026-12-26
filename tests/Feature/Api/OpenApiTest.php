<?php

namespace Tests\Feature\Api;

use App\Models\Label;
use App\Models\Runner;
use App\Models\User;
use App\Support\Guide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** docs/openapi.json và JSON mẫu trong docs/API.md phải khớp API thật: thêm route hay đổi trường mà quên tài liệu thì hỏng ở đây. */
class OpenApiTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    /** @return array<string, mixed> */
    private function spec(string $locale = 'vi'): array
    {
        return json_decode(Guide::openApi($locale), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_signed_in_users_download_the_file_with_the_real_address()
    {
        $this->get('/guides/openapi.json')->assertRedirect('/login');
        $response = $this->actingAs(User::factory()->create())->get('/guides/openapi.json')->assertOk()->assertDownload('openapi.json');
        $this->assertSame(url('/api/v1'), $response->json('servers.0.url'));
        $this->assertStringContainsString('href="/guides/openapi.json" download', Guide::render('api', 'vi')['html']);
        $this->assertStringContainsString('href="/guides/openapi.json" download', Guide::render('api', 'en')['html']);
    }

    public function test_every_route_is_described_and_nothing_else()
    {
        $routes = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $path = substr($route->uri(), strlen('api/v1'));

            // /runner/* chỉ dành cho runner: docs/RUNNER.md
            if (! str_starts_with($route->uri(), 'api/v1/') || str_starts_with($path, '/runner/')) {
                continue;
            }

            foreach (str_contains($path, '{list}') ? ['ambiguities', 'risks'] : [''] as $list) {
                $routes[] = strtolower($route->methods()[0]).' '.str_replace('{list}', $list, $path);
            }
        }

        $described = [];

        foreach ($this->spec()['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $described[] = "{$method} {$path}";
                $names = array_map(fn (array $p) => $this->resolve($p), $operation['parameters'] ?? []);
                preg_match_all('/{(\w+)}/', $path, $m);
                $this->assertEqualsCanonicalizing($m[1], array_column(array_filter($names, fn ($p) => $p['in'] === 'path'), 'name'), "{$method} {$path}");
            }
        }

        $this->assertEqualsCanonicalizing($routes, $described);
        $ids = array_merge(...array_map(fn (array $ops) => array_column($ops, 'operationId'), array_values($this->spec()['paths'])));
        $this->assertSame($ids, array_values(array_unique($ids)));
    }

    public function test_both_languages_describe_the_same_api()
    {
        $this->assertSame($this->shape($this->spec()), $this->shape($this->spec('en')));
        $this->assertNotSame($this->spec(), $this->spec('en'));
    }

    public function test_samples_in_the_guide_match_the_schemas()
    {
        foreach (['vi', 'en'] as $locale) {
            preg_match_all('/^### `GET (\S.*?)`\n\n```json\n(.*?)\n```/ms', (string) file_get_contents(Guide::path('api', $locale)), $m, PREG_SET_ORDER);
            $this->assertCount(17, $m);

            foreach ($m as [, $path, $json]) {
                $this->assertMatches('get', $path, json_decode($json, true, flags: JSON_THROW_ON_ERROR), "{$locale} {$path}");
            }
        }
    }

    /** Trang Gọi thử API điền sẵn các mẫu này: thiếu hay sai trường thì bấm gửi là lỗi */
    public function test_samples_in_the_file_match_the_schemas()
    {
        foreach (['vi', 'en'] as $locale) {
            foreach ($this->spec($locale)['paths'] as $path => $operations) {
                foreach ($operations as $method => $operation) {
                    $media = [
                        'gửi' => $operation['requestBody']['content']['application/json'] ?? null,
                        'trả về' => $operation['responses']['200']['content']['application/json'],
                        'chờ duyệt' => $operation['responses']['202']['content']['application/json'] ?? null,
                    ];

                    foreach (array_filter($media) as $side => $content) {
                        $this->assertArrayHasKey('example', $content, "{$locale} {$method} {$path} {$side}");
                        $this->check($content['schema'], $content['example'], "{$locale} {$method} {$path} {$side}");
                    }
                }
            }
        }
    }

    public function test_real_responses_match_the_schemas()
    {
        Storage::fake('local');
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        Label::create(['project_id' => $project->id, 'name' => 'Backend', 'color' => 'red']);
        $token = (string) $this->actingAs($pm)->postJson('/projects/CRM/tokens', ['name' => 'CI', 'write' => true, 'days' => 30])->assertCreated()->json('token');
        $call = function (string $method, string $path, array $data = [], ?string $as = null) use ($token): TestResponse {
            $this->app['auth']->forgetGuards();
            $response = $this->json($method, '/api/v1'.$path, $data, ['Authorization' => "Bearer {$token}"]);
            $this->assertLessThan(300, $response->status(), "{$method} {$path}: ".$response->getContent());
            $this->assertMatches($method, $as ?? $path, $response->json(), "{$method} {$path}", (string) $response->status());

            return $response;
        };
        $p = '/projects/CRM';
        $batch = [
            'modules' => [['prefix' => 'LOGIN', 'name' => 'Đăng nhập', 'folder' => 'login']],
            'stories' => [['code' => 'STORY-LOGIN-01', 'title' => 'Giao diện']],
            'requirements' => [['req_id' => 'REQ-LOGIN-01', 'title' => 'Mở trang', 'platforms' => ['web'], 'story' => 'STORY-LOGIN-01']],
            'test_cases' => array_map(fn (int $n) => ['tc_id' => "CRM_LOGIN_TC_00{$n}", 'platform' => 'web', 'scenario' => "Kịch bản {$n}", 'req_ids' => ['REQ-LOGIN-01'], 'automation' => 'yes'], [1, 2]),
            'ambiguities' => [['amb_id' => 'AMB-LOGIN-01', 'question' => 'Khoá sau mấy lần?', 'level' => 'high']],
            'risks' => [['risk_id' => 'RISK-LOGIN-01', 'title' => 'Dữ liệu dùng chung']],
            'changes' => [['module' => 'LOGIN', 'date' => '2026-12-21', 'summary' => 'Khoá sau 3 lần']],
        ];
        $code = $call('POST', "{$p}/batches", $batch)->json('data.batch');
        $this->assertNull($call('POST', "{$p}/batches", $batch)->json('data.batch'));
        $call('GET', "{$p}/batches/{$code}", as: "{$p}/batches/{code}");

        // lần chạy, kết quả, bug, comment, retest
        $run = $call('POST', "{$p}/runs", ['name' => 'Smoke', 'platform' => 'web', 'tc_ids' => ['CRM_LOGIN_TC_001', 'CRM_LOGIN_TC_002']])->json('data.results.0.key');
        $call('POST', "{$p}/runs/{$run}/results", ['results' => [['tc_id' => 'CRM_LOGIN_TC_001', 'result' => 'fail', 'actual' => 'Trang trắng']]], "{$p}/runs/{key}/results");
        $call('POST', "{$p}/uploads", ['run' => $run, 'tc_id' => 'CRM_LOGIN_TC_001', 'name' => 'log.txt', 'size' => 5]);
        $made = $call('POST', "{$p}/work-items", ['items' => [
            ['type' => 'epic', 'title' => 'Đăng nhập'],
            ['type' => 'bug', 'title' => 'Trang trắng', 'severity' => 'major', 'tc_id' => 'CRM_LOGIN_TC_001', 'run' => $run, 'labels' => ['Backend'], 'module' => 'LOGIN', 'found_on' => '2026-12-20'],
        ]])->json('data.results');
        [$epic, $bug] = array_column($made, 'key');
        $call('PATCH', "{$p}/work-items/{$bug}", ['parent' => $epic, 'assignee' => $pm->email], "{$p}/work-items/{key}");
        $call('PATCH', "{$p}/work-items/{$bug}", ['parent' => $epic], "{$p}/work-items/{key}"); // không đổi gì
        $call('POST', "{$p}/work-items/{$bug}/comments", ['body' => 'Đã xem'], "{$p}/work-items/{key}/comments");
        $call('POST', "{$p}/work-items/{$bug}/retests", ['result' => 'not_fixed'], "{$p}/work-items/{key}/retests");

        // CI
        $this->app['auth']->forgetGuards();
        $xml = '<?xml version="1.0"?><testsuites><testsuite name="Login"><testcase name="CRM_LOGIN_TC_001 mở trang" time="1"/></testsuite></testsuites>';
        $sent = $this->post("/api/v1{$p}/automation", ['file' => UploadedFile::fake()->createWithContent('r.xml', $xml), 'run_id' => '9'], ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'])->assertOk();
        $this->assertMatches('post', "{$p}/automation", $sent->json(), 'automation');

        // sửa trên web để có mục cần kéo về file
        $file = ['path' => 'docs/requirements/login/x.md', 'content' => "# x\n"];
        $call('POST', "{$p}/files", ['dry_run' => true, 'files' => [$file]]);
        $call('POST', "{$p}/files", ['files' => [$file]]);
        $call('GET', "{$p}/documents/content?path=".urlencode($file['path']), as: "{$p}/documents/content");
        $this->actingAs($pm)->post("{$p}/test-cases", ['module' => 'LOGIN', 'platform' => 'web', 'scenario' => 'Tạo trên web', 'priority' => 'medium'])->assertSessionHasNoErrors();
        $pending = $call('GET', "{$p}/pull")->json('data');
        $this->assertNotEmpty($pending);
        $this->assertNotEmpty($call('POST', "{$p}/pull", ['files' => [['path' => $pending[0]['file'], 'content' => null]]])->json('data.items'));
        $call('POST', "{$p}/pull/ack", ['items' => [array_intersect_key($pending[0], ['type' => 1, 'key' => 1, 'version' => 1])]]);

        foreach (['modules', 'stories', 'requirements', 'test-cases', 'ambiguities', 'risks', 'documents', 'changes', 'work-items', 'runs', 'automation', 'automation/cases'] as $list) {
            $this->assertNotEmpty($call('GET', "{$p}/{$list}")->json('data'), $list);
        }

        // runner và job
        $laptop = Runner::create(['project_id' => $project->id, 'user_id' => $pm->id, 'name' => 'QA-PC']);
        $laptop->update(['agents' => [['id' => 'claude-code', 'version' => null]], 'workflows' => ['execute-test-cases'], 'version' => '1.2.0', 'last_seen_at' => now(), 'devices' => [['os' => 'Android', 'version' => '17', 'name' => 'Pixel', 'kind' => 'virtual', 'cloud' => null]]]);
        $this->assertSame('online', $call('GET', "{$p}/runners")->json('data.0.state'));
        $job = $call('POST', "{$p}/jobs", ['run' => $run, 'cases' => 'all'])->json('data.key');
        $call('GET', "{$p}/jobs/{$job}", as: "{$p}/jobs/{key}");

        $call('GET', '/me');
        $call('GET', "{$p}/requirements/REQ-LOGIN-01", as: "{$p}/requirements/{id}");
        $call('GET', "{$p}/test-cases/CRM_LOGIN_TC_001", as: "{$p}/test-cases/{id}");
        $call('GET', "{$p}/work-items/{$bug}", as: "{$p}/work-items/{key}");
        $call('GET', "{$p}/work-items/{$epic}", as: "{$p}/work-items/{key}");
        $call('GET', "{$p}/runs/{$run}", as: "{$p}/runs/{key}");

        $options = $call('GET', "{$p}/ticket-options")->json('data');
        $this->assertSame(['todo', 'todo'], [$options['statuses'][0]['key'], $options['statuses'][0]['group']]);
        $this->assertSame([['id' => $pm->id, 'name' => $pm->name]], $options['members']);
        $this->assertSame($bug, $call('GET', "{$p}/work-items?label={$options['labels'][0]['id']}", as: "{$p}/work-items")->json('data.0.key'));
    }

    /** Phần không dịch của file: bỏ chữ mô tả và tên file ví dụ */
    private function shape(mixed $node, bool $isMap = false): mixed
    {
        if (! is_array($node)) {
            return $node;
        }

        $out = [];

        foreach ($node as $key => $value) {
            if ($key === 'example' && ! $isMap && is_array($value)) {
                continue; // JSON mẫu có chữ dịch, đã đối chiếu riêng với schema
            }

            if ($isMap || ! in_array($key, ['description', 'summary', 'tags'], true) || is_int($key)) {
                $out[$key] = $this->shape($value, $key === 'properties' && ! $isMap); // trường dữ liệu tên description, tags thì giữ
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function resolve(array $node): array
    {
        if (! isset($node['$ref'])) {
            return $node;
        }

        $found = data_get($this->spec(), str_replace('/', '.', substr($node['$ref'], 2)));
        $this->assertIsArray($found, $node['$ref']);

        return $found;
    }

    private function assertMatches(string $method, string $path, mixed $data, string $at, string $status = '200'): void
    {
        $same = fn (string $p): string => (string) preg_replace('/{[^}]+}/', '{}', preg_replace('~^/projects/[^/]+~', '/projects/{}', $p));

        foreach ($this->spec()['paths'] as $known => $operations) {
            if ($same($known) === $same($path) && isset($operations[strtolower($method)])) {
                $this->check($operations[strtolower($method)]['responses'][$status]['content']['application/json']['schema'], $data, $at);

                return;
            }
        }

        $this->fail("Không có trong openapi.json: {$method} {$path}");
    }

    /** @param  array<string, mixed>  $schema */
    private function check(array $schema, mixed $data, string $at): void
    {
        $schema = $this->resolve($schema);

        if ($data === null) {
            $this->assertTrue($schema['nullable'] ?? false, "{$at}: null");

            return;
        }

        if (isset($schema['enum'])) {
            $this->assertContains($data, $schema['enum'], $at);
        }

        match ($schema['type']) {
            'string' => $this->assertIsString($data, $at),
            'integer' => $this->assertIsInt($data, $at),
            'boolean' => $this->assertIsBool($data, $at),
            default => $this->assertIsArray($data, $at),
        };

        if ($schema['type'] === 'array') {
            $this->assertTrue(array_is_list($data), $at);

            foreach ($data as $i => $item) {
                $this->check($schema['items'], $item, "{$at}[{$i}]");
            }
        } elseif (isset($schema['properties'])) {
            $this->assertSame([], array_values(array_diff($schema['required'] ?? [], array_keys($data))), "{$at}: thiếu trường");
            $this->assertSame([], array_values(array_diff(array_keys($data), array_keys($schema['properties']))), "{$at}: trường chưa ghi trong tài liệu");

            foreach ($data as $key => $value) {
                $this->check($schema['properties'][$key], $value, "{$at}.{$key}");
            }
        } elseif (isset($schema['additionalProperties'])) {
            foreach ($data as $key => $value) {
                $this->check($schema['additionalProperties'], $value, "{$at}.{$key}");
            }
        }
    }
}
