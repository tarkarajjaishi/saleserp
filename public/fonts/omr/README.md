# AED and OMR currency sign font subsets

`unifont-aed-18.0.01.woff2` contains only U+20C3 (UAE dirham sign), and
`unifont-omr-18.0.01.woff2` contains only U+20C4 (Omani rial sign). Both are
subsets of GNU Unifont 18.0.01 (`unifont-18.0.01.otf`). The upstream release
notes credit David Corbett with drawing the Omani rial glyph. The subsets retain
upstream copyright and license metadata and are distributed under the SIL Open
Font License 1.1 in `OFL-1.1.txt`.

Both CSS faces use the existing `SalePro OMR` family name so current invoice and
receipt templates also render AED without further template changes.

Source: https://ftp.gnu.org/gnu/unifont/unifont-18.0.01/unifont-18.0.01.otf

Project and attribution: https://unifoundry.com/unifont/index.html

Created with fontTools subset, preserving copyright and license metadata and
restricting each character map to its currency sign. The CSS uses relative font
URLs so subdirectory installations resolve them alongside the stylesheet.
