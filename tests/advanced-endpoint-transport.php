<?php
/** Regression test: endpoint definitions can exceed the normal API response cap. */
declare(strict_types=1);

require_once dirname( __DIR__ ) . '/src/Bootstrap/Autoloader.php';
\WPHogKit\Bootstrap\Autoloader::register();
define( 'WPHOGKIT_VERSION', 'fixture' );

use WPHogKit\Core\Connection\AdvancedWebAnalyticsEndpoint as Endpoint;
use WPHogKit\Core\Connection\Profile;
use WPHogKit\Core\Connection\Transport;

$queue = array();
$calls = array();
function wp_json_encode( mixed $data ): string|false { return json_encode( $data ); }
function is_wp_error( mixed $response ): bool { return false; }
function wp_remote_retrieve_response_code( array $response ): int { return $response['status']; }
function wp_remote_retrieve_header( array $response, string $key ): string { return $response['type']; }
function wp_remote_retrieve_body( array $response ): string { return $response['body']; }
function mock_request( string $method, string $url, array $args ): array {
	global $queue, $calls;
	$calls[] = array( $method, $url, $args['limit_response_size'] );
	$response = array_shift( $queue );
	if ( ! is_array( $response ) ) {
		throw new RuntimeException( 'Unexpected request' );
	}
	// WordPress HTTP may truncate the body to limit_response_size.
	$response['body'] = substr( $response['body'], 0, $args['limit_response_size'] );
	return $response;
}
function wp_safe_remote_get( string $url, array $args ): array { return mock_request( 'GET', $url, $args ); }
function wp_safe_remote_post( string $url, array $args ): array { return mock_request( 'POST', $url, $args ); }
function fixture_response( int $status, string $body, string $type = 'application/json' ): array {
	return array( 'status' => $status, 'body' => $body, 'type' => $type );
}
function check( bool $assertion, string $message ): void {
	if ( ! $assertion ) { throw new RuntimeException( 'FAIL: ' . $message ); }
}

$profile = new Profile( 'eu', '12345', 'phx_fixture_key_not_real_0123456789' );
$host = 'example.com';
$timezone = 'UTC';
$query = Endpoint::query( $host, $timezone );
$definition = json_encode( array( 'query' => array( 'kind' => 'HogQLQuery', 'query' => $query ), 'metadata' => str_repeat( 'x', 8192 ) ) );
check( strlen( $definition ) > Transport::MAX_RESPONSE, 'Fixture exceeds ordinary API limit' );
$report = fixture_response( 200, '{"results":[],"columns":[]}' );
$transport = new Transport();

// Existing definition lookup must not truncate the saved query.
$queue = array( fixture_response( 200, $definition ), $report );
$result = $transport->setup_advanced_web_analytics( $profile, $host, $timezone );
check( $result->ok && count( $calls ) === 2 && $calls[0][2] === Endpoint::MAX_DEFINITION_RESPONSE, 'Existing Endpoint can be reused' );
check( $calls[1][2] === Endpoint::MAX_RESPONSE, 'Report retains bounded response limit' );

// First-time creation must accept the same definition in both create and lookup responses.
$calls = array();
$queue = array( fixture_response( 404, '{}' ), fixture_response( 201, $definition ), fixture_response( 200, $definition ), $report );
$result = $transport->setup_advanced_web_analytics( $profile, $host, $timezone );
check( $result->ok && count( $calls ) === 4, 'Create, verify, then execute Endpoint' );
foreach ( array_slice( $calls, 0, 3 ) as $call ) {
	check( Endpoint::MAX_DEFINITION_RESPONSE === $call[2], 'Definition response cap applied consistently' );
}

// Over-limit responses and invalid JSON remain safely rejected, with distinct errors.
$queue = array( fixture_response( 200, str_repeat( 'x', Endpoint::MAX_DEFINITION_RESPONSE ) ) );
check( 'response_too_large' === $transport->setup_advanced_web_analytics( $profile, $host, $timezone )->error, 'Oversize response rejected' );
$queue = array( fixture_response( 200, '<html>invalid</html>', 'text/html' ) );
check( 'advanced_endpoint_lookup_invalid_response' === $transport->setup_advanced_web_analytics( $profile, $host, $timezone )->error, 'Malformed lookup distinguished' );
$queue = array( fixture_response( 200, '{"query":{"kind":"HogQLQuery","query":"SELECT 1"}}' ) );
check( 'endpoint_conflict' === $transport->setup_advanced_web_analytics( $profile, $host, $timezone )->error, 'Existing foreign definition is never overwritten' );
echo "PASS: large Endpoint definitions, create/reuse, report execution, invalid and oversized responses, conflict protection.\n";
