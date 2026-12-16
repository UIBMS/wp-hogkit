<?php
/**
 * Fixed, non-sensitive operation results. No response bodies or remote messages.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Core\Connection;

enum Result: string {
	case Verified          = 'verified';
	case Saved             = 'saved';
	case SavedTrackingUnavailable = 'saved-tracking-unavailable';
	case Removed           = 'removed';
	case Missing           = 'missing';
	case Invalid           = 'invalid';
	case Locked            = 'locked';
	case CryptoUnavailable = 'crypto-unavailable';
	case StorageFailed     = 'storage-failed';
	case Unauthorized      = 'unauthorized';
	case Forbidden         = 'forbidden';
	case NotFound          = 'not-found';
	case Throttled         = 'throttled';
	case Redirect          = 'redirect';
	case Network           = 'network';
	case RemoteError       = 'remote-error';
	case Unexpected        = 'unexpected';
	case VerifiedTrackingUnavailable = 'verified-tracking-unavailable';
}
