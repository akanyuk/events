<?php

/** A decoding failure is recoverable. Unsafe entries and storage errors are not. */
if (!class_exists('ReleaseFallback')) {
    class ReleaseFallback extends RuntimeException {}
}
