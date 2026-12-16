<?php

namespace Tests\Unit;

use App\Services\AndroidApplicationId;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class AndroidApplicationIdTest extends TestCase
{
    /** @test */
    public function it_supports_short_and_full_app_ids_without_firebase(): void
    {
        $resolver = new AndroidApplicationId();
        $this->assertSame('org.alphatilesapps.alphatiles.blue.engEnglish', $resolver->resolve('engEnglish'));
        $this->assertSame('org.example.engEnglish', $resolver->resolve('org.example.engEnglish'));
    }

    /** @test */
    public function it_uses_the_matching_package_from_the_firebase_file(): void
    {
        $json = json_encode(['client' => [
            ['client_info' => ['android_client_info' => ['package_name' => 'org.example.abc']]],
            ['client_info' => ['android_client_info' => ['package_name' => 'org.community.engEnglish']]],
        ]]);
        $resolver = new AndroidApplicationId();
        $this->assertSame('org.community.engEnglish', $resolver->resolve('engEnglish', $json));
        $this->assertSame('org.community.engEnglish', $resolver->resolve('org.community.engEnglish', $json));
    }

    /** @test */
    public function it_rejects_an_ambiguous_or_mismatched_firebase_package(): void
    {
        $json = json_encode(['client' => [
            ['client_info' => ['android_client_info' => ['package_name' => 'org.one.engEnglish']]],
            ['client_info' => ['android_client_info' => ['package_name' => 'org.two.engEnglish']]],
        ]]);
        $this->expectException(InvalidArgumentException::class);
        (new AndroidApplicationId())->resolve('engEnglish', $json);
    }

    /** @test */
    public function it_rejects_invalid_app_ids(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new AndroidApplicationId())->resolve('../invalid');
    }

    /** @test */
    public function it_rejects_a_firebase_file_without_the_selected_package(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new AndroidApplicationId())->resolve('engEnglish', '{"client":[]}');
    }
}
