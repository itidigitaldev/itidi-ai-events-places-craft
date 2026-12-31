<?php

namespace iti\craftitiplugin\errors;

/**
 * The hub couldn't answer (timeout, error, refused key). Deliberately separate from
 * ContentNotFoundException: a page must never be reported as gone because of this.
 */
class ContentUnavailableException extends ContentApiException
{
}
