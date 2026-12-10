<?php
/** Dependency-free helper for a trusted legacy producer; no ERP credentials. */
function netopenx_publish_job($inbox, array $job)
{
    $keys = array_keys($job);
    sort($keys);
    if ($keys !== array('quantity', 'reference', 'schema_version', 'sku', 'warehouse')
        || $job['schema_version'] !== 1 || !is_dir($inbox) || is_link($inbox)
        || !is_int($job['quantity']) || $job['quantity'] < 1 || $job['quantity'] > 1000) {
        return false;
    }
    foreach (array('reference', 'sku', 'warehouse') as $key) {
        if (!is_string($job[$key]) || !preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $job[$key])) {
            return false;
        }
    }
    $inbox = realpath($inbox);
    if ($inbox === false) {
        return false;
    }
    $payload = json_encode($job);
    if (!is_string($payload) || strlen($payload) > 4096) {
        return false;
    }

    $tmp = tempnam($inbox, '.partial-');
    if ($tmp === false) {
        return false;
    }
    if (dirname($tmp) !== $inbox) {
        @unlink($tmp);

        return false;
    }
    $written = file_put_contents($tmp, $payload);
    // link() publishes a complete file in one step and never replaces an existing job.
    $ok = $written === strlen($payload) && @link($tmp, $inbox.'/'.$job['reference'].'.json');
    @unlink($tmp);

    return $ok;
}
