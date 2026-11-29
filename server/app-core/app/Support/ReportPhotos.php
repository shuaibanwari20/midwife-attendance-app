<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Monthly work-report photo storage (feature 1 of his 2026-11-29 picks).
 *
 * Photos used to live only on the container's local disk and vanished on
 * every redeploy. When the R2_* variables are set (Cloudflare R2 — S3
 * compatible, free tier), photos go to the bucket and survive redeploys;
 * without them the store falls back to the local disk exactly as before.
 * The S3 client is a hand-rolled SigV4 signer — the app ships no AWS SDK.
 * R2_ENDPOINT may override the endpoint (used by the local test rig, and by
 * other S3-compatible providers — pair it with R2_REGION, since only R2
 * signs with the 'auto' region).
 */
class ReportPhotos
{
    public static function cloud(): bool
    {
        return (bool) (env('R2_ACCOUNT_ID') && env('R2_BUCKET')
            && env('R2_ACCESS_KEY_ID') && env('R2_SECRET_ACCESS_KEY'));
    }

    public static function put(string $key, string $bytes): void
    {
        if (! self::cloud()) {
            Storage::disk('local')->put($key, $bytes);

            return;
        }
        [$status] = self::s3('PUT', $key, $bytes);
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Report photo upload to object storage failed (HTTP '.$status.').');
        }
    }

    public static function exists(string $key): bool
    {
        if (! self::cloud()) {
            return Storage::disk('local')->exists($key);
        }
        [$status] = self::s3('HEAD', $key);

        return $status === 200;
    }

    public static function delete(string $key): void
    {
        if (! self::cloud()) {
            Storage::disk('local')->delete($key);

            return;
        }
        self::s3('DELETE', $key); // idempotent — a missing key is fine
    }

    public static function serve(string $key): Response
    {
        if (! self::cloud()) {
            return response()->file(Storage::disk('local')->path($key));
        }
        [$status, $body] = self::s3('GET', $key);
        if ($status !== 200) {
            abort(404);
        }

        return response($body, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /** @return array{0:int,1:string} [HTTP status, response body] */
    private static function s3(string $method, string $key, ?string $bytes = null): array
    {
        $account = (string) env('R2_ACCOUNT_ID');
        $bucket = (string) env('R2_BUCKET');
        $access = (string) env('R2_ACCESS_KEY_ID');
        $secret = (string) env('R2_SECRET_ACCESS_KEY');

        $base = (string) (env('R2_ENDPOINT') ?: 'https://'.$account.'.r2.cloudflarestorage.com');
        $urlHost = (string) parse_url($base, PHP_URL_HOST);
        $port = parse_url($base, PHP_URL_PORT);
        $host = $port ? $urlHost.':'.$port : $urlHost;
        $origin = (parse_url($base, PHP_URL_SCHEME) ?: 'https').'://'.$host;
        // The endpoint may carry a base path (e.g. Supabase's /storage/v1/s3);
        // SigV4 signs the FULL request path, so it must be part of the URI.
        $basePath = rtrim((string) (parse_url($base, PHP_URL_PATH) ?: ''), '/');
        // R2 signs with region 'auto'; other S3 providers need their real region.
        $region = (string) (env('R2_REGION') ?: 'auto');

        $uri = $basePath.'/'.$bucket.'/'.implode('/', array_map('rawurlencode', explode('/', $key)));
        $payload = $bytes ?? '';
        $payloadHash = hash('sha256', $payload);
        $amzDate = gmdate('Ymd\THis\Z');
        $date = gmdate('Ymd');

        $headers = [
            'host' => $host,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $amzDate,
        ];
        if ($method === 'PUT') {
            $headers['content-type'] = 'image/jpeg';
        }
        ksort($headers);
        $signed = implode(';', array_keys($headers));
        $canonical = $method."\n".$uri."\n\n";
        foreach ($headers as $k => $v) {
            $canonical .= $k.':'.$v."\n";
        }
        $canonical .= "\n".$signed."\n".$payloadHash;

        $scope = $date.'/'.$region.'/s3/aws4_request';
        $toSign = "AWS4-HMAC-SHA256\n".$amzDate."\n".$scope."\n".hash('sha256', $canonical);
        $kDate = hash_hmac('sha256', $date, 'AWS4'.$secret, true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $toSign, $kSigning);

        $curlHeaders = ['Authorization: AWS4-HMAC-SHA256 Credential='.$access.'/'.$scope.', SignedHeaders='.$signed.', Signature='.$signature];
        foreach ($headers as $k => $v) {
            if ($k !== 'host') {
                $curlHeaders[] = $k.': '.$v;
            }
        }

        $ch = curl_init($origin.$uri);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $curlHeaders,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
        ]);
        if ($method === 'HEAD') {
            curl_setopt($ch, CURLOPT_NOBODY, true);
        }
        if ($method === 'PUT') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return [$status, is_string($body) ? $body : ''];
    }
}
