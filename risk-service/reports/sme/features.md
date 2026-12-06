# PB-66: the features and the three sets

Built by `ml.sme.dataset.build_features`.

| feature | in sets | built from | meaning | on our form? | platform note |
|---|---|---|---|---|---|
| sector | existing, deployable, full | NAICS | One of our 15 SME sectors, mapped from the NAICS industry code by naics_sectors.csv; the sectors with under 1% of development loans (agriculture, fisheries, gambling and adult entertainment), and unknown or missing ones, pooled as less_common. | yes | Yes: the SME profile's sector. Fisheries has only 256 loans in FY2001-2005 and US accommodation is hotels and motels, not resorts, so the two sectors that matter most in the Maldives are the ones the data knows least about (docs/model-transfer.md). |
| new_business | existing, deployable, full | NewExist | 1 when the business has been operating for two years or less (the SBA's definition), else 0. | yes | Yes: derived from the SME profile's years_operating (0, 1 or 2 is new). |
| amount_usd | existing, deployable, full | GrAppv | Amount approved, in US dollars. The platform converts its MVR amount at MVR 15.42 per USD. | yes | Yes: the request's amount / 15.42. Nominal 2001-07 dollars, and requests under about MVR 62,000 are below every training loan. |
| employees | deployable, full | NoEmp | Number of people employed by the business. | new field | New field on the SME form: number of employees. |
| franchise | deployable, full | FranchiseCode | 1 when the business is a franchise, else 0. | new field | New field on the SME form: is the business a franchise (yes/no)? |
| urban | full | UrbanRural | 1 for an urban business, 0 for rural; undefined is missing. | not used | Could be derived from the SME's island (Malé or a city council against an atoll island), but left out of the deployable set: it is weak, the US direction may not transfer, and it brings back the location proxy PB-12 removed. Benchmark only. |
| naics_sector | full | NAICS | The 2-digit NAICS sector (20 groups), finer than our 15. | no | No: our form has the 15 platform sectors. Measures what the coarser mapping costs. |
| jobs_created | full | CreateJob | Jobs the business expects the loan to create (an SBA application field). | no | No: not on our form. |
| jobs_retained | full | RetainedJob | Existing jobs the business expects the loan to keep (an SBA application field). | no | No: not on our form. |
