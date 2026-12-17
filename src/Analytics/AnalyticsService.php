<?php
/**
 * Bounded aggregate Web Analytics reports using PostHog's supported digest API.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Analytics;

use WPHogKit\Core\Connection\Connection;

final class AnalyticsService {
	public const RANGES = array( 1, 7, 30, 90 );

	public function __construct( private readonly Connection $connection = new Connection() ) {}

	/** @return array{ok:true,code:'',data:array<string,mixed>}|array{ok:false,code:string,http_status:int,data:array{}} */
	public function report( int $days, int $cache_limit ): array {
		if ( ! in_array( $days, self::RANGES, true ) ) {
			return self::failure( 'invalid_range' );
		}
		$profile = $this->connection->summary( true );
		if ( 'saved' !== ( $profile['state'] ?? '' ) || ! isset( $profile['region'], $profile['projectId'] ) ) {
			return self::failure( 'not_connected' );
		}
		$key    = AnalyticsCache::key( $profile['region'], $profile['projectId'], $days );
		$cached = AnalyticsCache::get( $key, $cache_limit );
		if ( null !== $cached ) {
			$cached['cached'] = true;
			return array( 'ok' => true, 'code' => '', 'data' => $cached );
		}
		$response = $this->connection->web_analytics_digest( $days );
		if ( ! $response->ok ) {
			return self::failure( $response->error, $response->http_status );
		}
		$report = self::normalize( $response->data, $days );
		if ( null === $report ) {
			return self::failure( 'invalid_response' );
		}
		$report['cached'] = false;
		AnalyticsCache::put( $key, $report, $cache_limit );
		return array( 'ok' => true, 'code' => '', 'data' => $report );
	}

	/** @param array<string,mixed> $data @return array<string,mixed>|null */
	private static function normalize( array $data, int $days ): ?array {
		$fields = array(
			'visitors'             => 'count',
			'pageviews'            => 'count',
			'sessions'             => 'count',
			'bounce_rate'          => 'ratio',
			'avg_session_duration' => 'duration',
		);
		$metrics    = array();
		$comparison = array();
		foreach ( $fields as $field => $kind ) {
			if ( ! isset( $data[ $field ] ) || ! is_array( $data[ $field ] ) || ! array_key_exists( 'current', $data[ $field ] ) ) {
				return null;
			}
			$current_value  = $data[ $field ]['current'];
			$previous_value = $data[ $field ]['previous'] ?? null;
			$current        = self::metric_value( $current_value, $kind );
			$previous       = null === $previous_value ? null : self::metric_value( $previous_value, $kind );
			if ( null === $current_value && 'ratio' === $kind && 0 === ( $metrics['sessions'] ?? null ) ) {
				$current = '—';
			}
			if ( null === $previous_value && 'ratio' === $kind && 0 === ( $comparison['sessions']['previous'] ?? null ) ) {
				$previous = '—';
			}
			if ( null === $current || ( null !== $previous_value && null === $previous ) ) {
				return null;
			}
			$name = 'avg_session_duration' === $field ? 'averageSessionDuration' : ( 'bounce_rate' === $field ? 'bounceRate' : $field );
			$metrics[ $name ] = $current;
			$change = $data[ $field ]['change'] ?? null;
			$comparison[ $name ] = array(
				'previous' => $previous,
				'percent'  => self::change_percent( is_array( $change ) ? ( $change['percent'] ?? null ) : null ),
			);
		}

		$pages   = self::normalize_list( $data['top_pages'] ?? array(), 'page' );
		$sources = self::normalize_list( $data['top_sources'] ?? array(), 'source' );
		$goals   = self::normalize_list( $data['goals'] ?? array(), 'goal' );
		if ( null === $pages || null === $sources || null === $goals ) {
			return null;
		}

		$metadata = isset( $data['metadata'] ) && is_array( $data['metadata'] ) ? $data['metadata'] : array();
		$notes    = array();
		if ( isset( $metadata['notes'] ) && is_array( $metadata['notes'] ) && array_is_list( $metadata['notes'] ) ) {
			foreach ( array_slice( $metadata['notes'], 0, 10 ) as $note ) {
				$text = self::text( $note, 600 );
				if ( null !== $text ) {
					$notes[] = $text;
				}
			}
		}

		return array(
			'range' => array(
				'days'               => $days,
				'startDate'          => self::date( $metadata['date_from'] ?? null ),
				'endDate'            => self::date( $metadata['date_to'] ?? null ),
				'timezone'           => self::text( $metadata['timezone'] ?? null, 80 ),
				'filterTestAccounts' => is_bool( $metadata['filter_test_accounts'] ?? null ) ? $metadata['filter_test_accounts'] : null,
			),
			'metrics'        => $metrics,
			'comparison'     => $comparison,
			'topPages'       => $pages,
			'topSources'     => $sources,
			'goals'           => $goals,
			'dataStatus'      => self::text( $metadata['data_status'] ?? null, 40 ) ?? 'unknown',
			'notes'           => $notes,
			'generatedAtUtc'  => gmdate( 'Y-m-d H:i:s' ),
		);
	}

	/** @return int|float|string|null */
	private static function metric_value( mixed $value, string $kind ): int|float|string|null {
		if ( 'duration' === $kind ) {
			if ( null === $value ) {
				return '—';
			}
			if ( ! is_string( $value ) ) {
				return null;
			}
			$text = self::text( $value, 64 );
			return null === $text ? ( '' === trim( $value ) ? '—' : null ) : $text;
		}
		if ( ! is_int( $value ) && ! is_float( $value ) && ! ( is_string( $value ) && is_numeric( $value ) ) ) {
			return null;
		}
		$number = (float) $value;
		if ( ! is_finite( $number ) || $number < 0 || $number > 9007199254740991 ) {
			return null;
		}
		if ( 'count' === $kind ) {
			return floor( $number ) === $number ? (int) $number : null;
		}
		if ( 'ratio' === $kind ) {
			return $number <= 1 ? $number : null;
		}
		return null;
	}

	private static function change_percent( mixed $value ): ?float {
		if ( ! is_int( $value ) && ! is_float( $value ) && ! ( is_string( $value ) && is_numeric( $value ) ) ) {
			return null;
		}
		$number = (float) $value;
		return is_finite( $number ) && abs( $number ) <= 1000000 ? round( $number, 1 ) : null;
	}

	/** @param mixed $value @return list<array<string,int|string|null>>|null */
	private static function normalize_list( mixed $value, string $kind ): ?array {
		if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > 20 ) {
			return null;
		}
		$items = array();
		foreach ( $value as $item ) {
			if ( ! is_array( $item ) ) {
				return null;
			}
			$change  = $item['change'] ?? null;
			$percent = self::change_percent( is_array( $change ) ? ( $change['percent'] ?? null ) : null );
			if ( 'page' === $kind ) {
				$host_value = $item['host'] ?? null;
				$host  = is_string( $host_value ) ? trim( sanitize_text_field( $host_value ) ) : null;
				$path  = self::text( $item['path'] ?? null, 300 );
				$count = self::metric_value( $item['visitors'] ?? null, 'count' );
				if ( null === $host || strlen( $host ) > 200 || null === $path || ! is_int( $count ) ) {
					return null;
				}
				$items[] = array( 'host' => $host, 'path' => $path, 'visitors' => $count, 'percent' => $percent );
			} elseif ( 'source' === $kind ) {
				$name  = self::text( $item['name'] ?? null, 200 );
				$count = self::metric_value( $item['visitors'] ?? null, 'count' );
				if ( null === $name || ! is_int( $count ) ) {
					return null;
				}
				$items[] = array( 'name' => $name, 'visitors' => $count, 'percent' => $percent );
			} else {
				$name  = self::text( $item['name'] ?? null, 200 );
				$count = self::metric_value( $item['conversions'] ?? null, 'count' );
				if ( null === $name || ! is_int( $count ) ) {
					return null;
				}
				$items[] = array( 'name' => $name, 'conversions' => $count, 'percent' => $percent );
			}
		}
		return $items;
	}

	private static function date( mixed $value ): ?string {
		$text = self::text( $value, 40 );
		if ( null === $text ) {
			return null;
		}
		$date = substr( $text, 0, 10 );
		if ( 1 !== preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $date ) || ! checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ) ) ) {
			return null;
		}
		return $date;
	}

	private static function text( mixed $value, int $max_length ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$text = trim( sanitize_text_field( $value ) );
		return '' !== $text && strlen( $text ) <= $max_length ? $text : null;
	}

	/** @return array{ok:false,code:string,http_status:int,data:array{}} */
	private static function failure( string $code, int $http_status = 0 ): array {
		return array( 'ok' => false, 'code' => $code, 'http_status' => $http_status, 'data' => array() );
	}
}
