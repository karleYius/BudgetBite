<?php

namespace Tests\Feature;

use App\Services\FoodImages;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

class FoodImagesS3Test extends TestCase
{
    public function test_supabase_upload_sends_the_image_content_type_without_an_object_acl(): void
    {
        $requests = [];
        config([
            'filesystems.food_images' => 's3',
            'filesystems.disks.s3' => [
                'driver' => 's3',
                'key' => 'test-access-key',
                'secret' => 'test-secret-key',
                'region' => 'us-east-1',
                'bucket' => 'food-images',
                'endpoint' => 'https://storage.example.invalid/storage/v1/s3',
                'use_path_style_endpoint' => true,
                'http_handler' => static function (RequestInterface $request) use (&$requests) {
                    $requests[] = $request;

                    return Create::promiseFor(new Response(200, ['ETag' => '"test-etag"']));
                },
            ],
        ]);
        $image = new UploadedFile(resource_path('js/Pages/Student/budgetbite-hero.jpg'), 'food.jpg', 'image/jpeg', null, true);

        $key = app(FoodImages::class)->store($image, 42);

        $this->assertCount(1, $requests);
        $request = $requests[0];
        $this->assertSame('PUT', $request->getMethod());
        $this->assertSame('/storage/v1/s3/food-images/'.$key, $request->getUri()->getPath());
        $this->assertFalse($request->hasHeader('x-amz-acl'));
        $this->assertSame('image/jpeg', $request->getHeaderLine('Content-Type'));
    }
}
