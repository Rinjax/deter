<?php

namespace App\Enums;

/**
 * Why the listener dropped a message. Used as the `reason` in the mqtt log and
 * in the per-minute counts, so the values are stable machine-readable strings.
 */
enum RejectionReasonEnum: string
{
    /** The topic isn't weather/v1/devices/{valid device ID}/{known type}. */
    case InvalidTopic = 'invalid_topic';

    /** The device ID isn't provisioned in the devices table. */
    case UnknownDevice = 'unknown_device';

    /** The payload is larger than IncomingMessageParser::MAX_PAYLOAD_BYTES. */
    case PayloadTooLarge = 'payload_too_large';

    /** The payload isn't a JSON object. */
    case InvalidJson = 'invalid_json';

    /** A field is missing, has the wrong type, or is outside its range. */
    case InvalidField = 'invalid_field';

    /** The device timestamp is older than the retention window for its type. */
    case TooOld = 'too_old';

    /** The device timestamp is more than 5 minutes ahead. Not stored, but still checked for clock skew. */
    case TooFarInFuture = 'too_far_in_future';
}
