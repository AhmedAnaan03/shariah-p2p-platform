# PB-66: default rate by amount, before and after leaving the two lenders out

Development years (FY2001-2005). Without the two lenders the rate falls with the amount over the bulk of the data. It is not monotone at the small end: the few loans under USD 10,000 default less than those of USD 10,000 to 14,999, where other volume lenders' USD 10,000 loans sit. This overall curve mixes firm sizes; `amount-curve-by-size.md` holds size fixed, which is why the saved model has no monotone constraint.

| amount (USD) | loans, all lenders | default rate, all lenders | loans, without the two lenders | default rate, without the two lenders |
|---|---:|---:|---:|---:|
| 0 to 4,999 | 48 | 4.17% | 48 | 4.17% |
| 5,000 to 5,999 | 7,101 | 43.88% | 464 | 16.38% |
| 6,000 to 9,999 | 951 | 25.45% | 590 | 10.34% |
| 10,000 to 14,999 | 5,966 | 30.87% | 3,521 | 24.85% |
| 15,000 to 24,999 | 6,817 | 19.83% | 6,163 | 18.42% |
| 25,000 to 34,999 | 11,448 | 22.62% | 11,385 | 22.62% |
| 35,000 to 49,999 | 10,774 | 18.61% | 10,737 | 18.64% |
| 50,000 to 74,999 | 23,135 | 22.34% | 22,957 | 22.41% |
| 75,000 to 99,999 | 12,837 | 16.13% | 12,737 | 16.18% |
| 100,000 to 129,999 | 17,853 | 16.47% | 17,598 | 16.54% |
| 130,000 and above | 94,506 | 11.11% | 93,141 | 11.14% |
