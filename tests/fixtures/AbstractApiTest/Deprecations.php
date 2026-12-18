<?php

namespace Fixture;

/**
 * @deprecated 1.2.0 Use {@see Other} instead.
 * @internal
 */
class Old
{
    /**
     * @deprecated 1.2.0 Use something
     *   that wraps over lines
     */
    public function wrapped(): void
    {
    }

    /**
     * @deprecated Use something else
     */
    public function noVersion(): void
    {
    }

    /**
     * @deprecated 1.2 Short version
     * @deprecated 2.0.0 Another
     */
    public function twoTags(): void
    {
    }

    /**
     * @deprecated
     */
    public function noMessage(): void
    {
    }

    /**
     * @internal
     */
    public function hidden(): void
    {
    }

    public function plain(): void
    {
    }
}
