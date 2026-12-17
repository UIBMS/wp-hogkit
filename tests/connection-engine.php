<?php
/** Standalone connection engine tests using a simulated WordPress HTTP boundary. */
declare(strict_types=1);

require_once dirname( __DIR__ ) . '/src/Bootstrap/Autoloader.php';
\WPHogKit\Bootstrap\Autoloader::register();
define( 'WPHOGKIT_VERSION', '0.0.13' );

use WPHogKit\Core\Connection\Connection;
use WPHogKit\Core\Connection\Profile;
use WPHogKit\Core\Connection\Result;
use WPHogKit\Core\Connection\Transport;
use WPHogKit\Core\Connection\Vault;
use WPHogKit\Core\Storage\Identifiers;

$options = array();
$calls = array();
$writes = array();
$fail_write = false;
$blog = 1;
class WP_Error {}
function get_current_network_id(): int { return 1; }
function get_current_blog_id(): int { global $blog; return $blog; }
function get_option( string $name, mixed $default = false ): mixed { global $options; return $options[ $name ] ?? $default; }
function update_option( string $name, mixed $data, bool $autoload = false ): bool {
	global $options, $writes, $fail_write;
	if ( $fail_write ) { return false; }
	$options[$name] = $data; $writes[] = array( $name, $autoload ); return true;
}
function delete_option( string $name ): bool { global $options, $writes, $fail_write; if ( $fail_write ) { return false; } unset( $options[$name] ); $writes[] = array( $name, 'delete' ); return true; }
function wp_safe_remote_get( string $url, array $args ): mixed { global $calls, $response; $calls[] = array( $url, $args ); return str_ends_with( $url, '/events_retention/' ) ? $response : reply( 200, '{"api_token":"phc_fixture_public_token_0123456789"}' ); }
function is_wp_error( mixed $value ): bool { return $value instanceof WP_Error; }
function wp_remote_retrieve_response_code( array $response ): int { return $response['status']; }
function wp_remote_retrieve_header( array $response, string $key ): string { return $response['type']; }
function wp_remote_retrieve_body( array $response ): string { return $response['body']; }
function check( bool $value, string $message ): void { if ( ! $value ) { throw new RuntimeException( 'FAIL: ' . $message ); } }
function rejects( Closure $operation ): void {
	try { $operation(); } catch ( LogicException | RuntimeException $error ) { return; }
	throw new RuntimeException( 'Expected rejection' );
}
function reply( int $code = 200, string $body = '{"retention_months":null,"retained_from":null}', string $type = 'application/json; charset=utf-8' ): array {
	return array( 'status' => $code, 'type' => $type, 'body' => $body );
}

$key = 'phx_fixture_key_not_real_0123456789';
$profile = new Profile( 'eu', '12345', $key );
foreach ( array( array('https://evil.invalid','123',$key), array('eu','0',$key), array('eu','1/../2',$key), array('us','1?url=evil',$key), array('eu','123',"abc\r\nAuthorization: other"), array('eu','123','phc_public_capture_key_only'), array('eu','123',str_repeat('a',513)) ) as $bad ) {
	rejects( fn() => new Profile( ...$bad ) );
}
check( ! Vault::available(), 'No fallback to database or built-in secrets' );
$no_vault = new Connection();
check( Result::CryptoUnavailable === $no_vault->connect( $profile ) && array() === $calls, 'Missing vault blocks remote requests' );
define( 'WPHOGKIT_VAULT_KEY', 'fixture-only-unique-non-production-key-1234567890' );
check( Vault::available(), 'Crypto backend required in this test' );
rejects( fn() => serialize( $profile ) );
$first = Vault::seal( $profile, 123456 );
$second = Vault::seal( $profile, 123456 );
check( $first['iv'] !== $second['iv'] && $first['ciphertext'] !== $second['ciphertext'], 'Randomized ciphertext' );
check( ! str_contains( serialize( $first ), $key ), 'No plaintext at rest' );
check( Vault::open( $first )['profile']->bearer() === $key, 'Authenticated round trip' );
foreach ( array('region'=>'us','project_id'=>'54321','verified_at'=>123457,'tag'=>base64_encode(str_repeat('x',16)),'iv'=>base64_encode(str_repeat('x',12)),'ciphertext'=>base64_encode(str_repeat('x',32)), 'version'=>99) as $field=>$bad ) {
	$corrupt = $first; $corrupt[$field] = $bad; rejects(fn()=>Vault::open($corrupt));
}
$blog = 2; rejects(fn()=>Vault::open($first)); $blog = 1;
ob_start(); var_dump($profile); $dump=ob_get_clean(); check(!str_contains($dump,$key),'Debug output redacted');

$connection = new Connection();
$option = Identifiers::CONNECTION_OPTION;
check( 'unconfigured' === $connection->summary()['state'] && array() === $calls && array() === $writes, 'Local summary performs no network or writes' );
check( Result::Missing === $connection->test(), 'No implicit connection' );
$response = reply(401, $key);
check( Result::Unauthorized === $connection->connect($profile) && array() === $writes, 'Failed first verification not persisted' );
$response = reply();
check( Result::Saved === $connection->connect($profile), 'Verified connect saved' );
check( array( array($option,false), array(Identifiers::TRACKING_OPTION,false) ) === $writes && !str_contains(serialize($options),$key), 'Nonautoload encrypted connection and public token options' );
$stored=$options[$option];
check( array('state'=>'saved') === $connection->summary(), 'Least-privilege summary' );
$summary=$connection->summary(true);
check( 'eu' === $summary['region'] && '12345' === $summary['projectId'] && !str_contains(json_encode($summary),$key) && !isset($summary['ciphertext']), 'Safe detailed summary' );
[$url,$args]=$calls[count($calls)-2];
check( 'https://eu.posthog.com/api/projects/12345/events_retention/' === $url, 'Fixed cloud endpoint' );
check( true===$args['sslverify'] && true===$args['reject_unsafe_urls'] && 0===$args['redirection'] && 10===$args['timeout'] && Transport::MAX_RESPONSE===$args['limit_response_size'] && array()===$args['cookies'], 'Bounded transport, TLS and redirect controls' );
check( 'Bearer '.$key===$args['headers']['Authorization'] && 'application/json'===$args['headers']['Accept'], 'Secret used only in bearer header' );
foreach ( array( 401=>Result::Unauthorized,403=>Result::Forbidden,404=>Result::NotFound,429=>Result::Throttled,301=>Result::Redirect,503=>Result::RemoteError,204=>Result::Unexpected,418=>Result::Unexpected ) as $status=>$expected ){
	$response=reply($status,$key); check($expected===$connection->test(),'Status mapping'); check($options[$option]===$stored,'Test never rewrites');
}
foreach(array(reply(200,'<html>ok</html>','text/html'),reply(200,'{}'),reply(200,'[]'),reply(200,'{"retention_months":"1","retained_from":null}'),reply(200,'{"retention_months":-1,"retained_from":null}'),reply(200,'{"retention_months":1,"retained_from":"bad"}'),reply(200,str_repeat('x',Transport::MAX_RESPONSE)),new WP_Error()) as $bad){
	$response=$bad; check(($bad instanceof WP_Error?Result::Network:Result::Unexpected)===$connection->test(),'Malformed/network response rejected');
}
$response=reply(403,$key);check(Result::Forbidden===$connection->connect(new Profile('us','1234',$key)) && $options[$option]===$stored,'Failed replacement retains old record');
$response=reply();$fail_write=true;check(Result::StorageFailed===$connection->connect(new Profile('us','1234',$key)) && $options[$option]===$stored,'Failed storage update retains record');$fail_write=false;
check(Result::Verified===$connection->test()&&$options[$option]===$stored,'Successful retest preserves the private record');
$wrong=$stored;$wrong['region']='us';$options[$option]=$wrong;
check('locked'===$connection->summary(true)['state'] && Result::Locked===$connection->test(),'Tamper blocks test');
check(Result::Removed===$connection->disconnect()&&!isset($options[$option]),'Known corrupted record can be removed');
$options[$option]=array('version'=>99,'data'=>'preserve');$before=count($calls);
check(Result::Locked===$connection->connect($profile)&&Result::Locked===$connection->disconnect()&&count($calls)===$before,'Unknown version preserved and no network');
unset($options[$option]);
check(Result::Saved===$connection->connect(new Profile('us','1234',$key)),'Verified US connection');
check('https://us.posthog.com/api/projects/1234/events_retention/'===$calls[count($calls)-2][0],'US region routed');
check(Result::Removed===$connection->disconnect() && Result::Removed===$connection->disconnect(),'Disconnect idempotent and local');
echo "PASS: exact targets, encrypted storage, tamper rejection, read-only bounded transport, failure mappings, safe summaries, verify-before-save, retest and removal.\n";
