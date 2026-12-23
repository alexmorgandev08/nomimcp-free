/**
 * The address of a REST route. With "Plain" permalinks, rest_url() ends in "?rest_route=/", so the query of the
 * path must continue with "&" rather than start a second "?".
 */
export function restUrl(root: string, path: string): string {
  return root.includes('?') ? root + path.replace('?', '&') : root + path
}
