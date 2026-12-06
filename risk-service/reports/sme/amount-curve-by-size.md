# PB-66: default rate by amount within each firm size

Development years (FY2001-2005), the two lenders left out. A monotone constraint acts with everything else held equal, so this, not the overall curve, is the shape it should follow. Within a firm size the rate rises with the amount up to USD 50,000-75,000 and falls above it: an inverted U inside the platform's range (up to USD 129,702), so neither direction fits it everywhere. With -1 the model scores every smaller amount at least as risky as the peak (docs/report-notes/PB-66.md).

| firm size | amount (USD) | loans | default rate |
|---|---|---:|---:|
| 1-2 employees | 0 to 9,999 | 730 | 13.42% |
| 1-2 employees | 10,000 to 24,999 | 5,894 | 22.41% |
| 1-2 employees | 25,000 to 49,999 | 10,793 | 20.59% |
| 1-2 employees | 50,000 to 74,999 | 8,276 | 21.05% |
| 1-2 employees | 75,000 to 129,999 | 9,857 | 17.12% |
| 1-2 employees | 130,000 and above | 20,673 | 13.44% |
| 3-7 employees | 0 to 9,999 | 281 | 10.68% |
| 3-7 employees | 10,000 to 24,999 | 2,904 | 19.46% |
| 3-7 employees | 25,000 to 49,999 | 8,328 | 21.93% |
| 3-7 employees | 50,000 to 74,999 | 9,609 | 24.00% |
| 3-7 employees | 75,000 to 129,999 | 12,610 | 17.38% |
| 3-7 employees | 130,000 and above | 28,412 | 12.02% |
| 8-20 employees | 0 to 9,999 | 69 | 13.04% |
| 8-20 employees | 10,000 to 24,999 | 756 | 14.29% |
| 8-20 employees | 25,000 to 49,999 | 2,477 | 18.37% |
| 8-20 employees | 50,000 to 74,999 | 4,049 | 22.55% |
| 8-20 employees | 75,000 to 129,999 | 6,087 | 14.87% |
| 8-20 employees | 130,000 and above | 27,010 | 10.27% |
| 21 or more | 0 to 9,999 | 22 | 9.09% |
| 21 or more | 10,000 to 24,999 | 130 | 12.31% |
| 21 or more | 25,000 to 49,999 | 524 | 13.93% |
| 21 or more | 50,000 to 74,999 | 1,023 | 17.99% |
| 21 or more | 75,000 to 129,999 | 1,781 | 10.44% |
| 21 or more | 130,000 and above | 17,046 | 8.27% |
