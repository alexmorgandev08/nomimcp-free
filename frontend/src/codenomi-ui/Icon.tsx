import type { LucideIcon, LucideProps } from 'lucide-react'

type Props = LucideProps & { icon: LucideIcon }

/**
 * A Lucide icon in the Codenomi style: as tall as the text around it (1em), Lucide's 2px line on its 24px
 * grid, aligned like Ant Design's own icons. Decorative: give the button or link around it a label.
 */
export function Icon({ icon: Glyph, ...props }: Props) {
  return <Glyph aria-hidden focusable="false" size="1em" strokeWidth={2} style={{ verticalAlign: '-0.125em' }} {...props} />
}
