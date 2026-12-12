# FYP Final Report Plan

Web-Based Shariah-Compliant P2P Financing and SME Crowdinvesting Platform with AI-Assisted Risk Analysis · Dec 8, 2026 · @Anaan

## Key decisions and constraints

The final report keeps IR Chapters 1–3, deletes IR Chapter 4 (Conclusion), and adds three new chapters: Chapter 4 Design and Implementation, Chapter 5 Result and Discussion, Chapter 6 Conclusion. This follows the 2023 "New FYP Structure Guidelines" template in the Sem 2 zip, which is the same template the IR already follows.

**Two structures exist in the zip.** The Sem 2 briefing slides and the 2019 Project Handbook use an older 10–11 chapter layout (System Architecture, Project Plan, Implementation, System Validation, Conclusions and Reflections). The 2023 template is newer, sits in the "Templates for Final Documentation" folder, and matches your IR, so it wins. The plan below still absorbs every item the older layout asks for (release plan, storyboards, critical evaluation, reflections), so a marker using either checklist finds everything.

**Length is the biggest risk.** The documents set limits that your IR already exceeds on its own:

| Source | Word limit | Page limit |
| --- | --- | --- |
| Final Document Standards (Sem 2 zip) | 18,000–20,000 words, excluding appendices | None stated |
| Project Handbook, Phase II | 15,000–20,000 words, excluding log sheets and appendices | 150–200 pages, including appendices |
| Sem 2 briefing slides | "10,000 words" | 200 pages, including appendices |
| Your IR today | About 32,000 words of body text (Word reports 36,278 in total) | 117 pages |

Adding 20,000 words takes the body to about 52,000 words. With diagrams, two screenshots per page, schema tables and test tables, the full report would land around 220–240 pages, over the 200-page ceiling. Confirm with Prof Vinesh before writing whether the word range is applied to the whole report or only to the new chapters, and whether 200 pages is enforced.

**Working budget used in this plan:** about 19,500 new words (17,800 in new chapters, 1,700 in updates to existing chapters), adding about 110 pages (about 230 in total). If the supervisor asks for a shorter report, the cut list is:

1. Trim Chapter 2 from about 17,500 words to about 12,000. Sections 2.2.1–2.2.3 and 2.2.7 have the most room.
2. Move full unit-test tables for low-risk screens (profile, password change, notifications) to an appendix and keep the high-risk modules in Chapter 5.
3. Show one screenshot per screen instead of two where the second adds nothing.
4. Cap Chapter 4 sample code at the five most important programs.

Appendices are only read when the body points to them (Sem 2 slides), so anything moved there needs a sentence in the body that sends the reader to it.

## Final report structure and word budget

The new writing is concentrated in Chapter 4 (about 9,000 words) and Chapter 5 (about 5,800), because those chapters carry the design and testing evidence. The "New words" column counts only writing added in Semester 2. Tables count toward Word's total, so keep long tables lean.

| Part | Status | New words | New pages (approx.) |
| --- | --- | --- | --- |
| Cover page (new template with SDG) | Replace | 0 | 0 |
| Declaration of Thesis Confidentiality | New form | 0 | 1 |
| Library Cataloguing Form | New form | 0 | 1 |
| Acknowledgement | Update | 50 | 0 |
| Abstract (max. 200 words) | Rewrite | 0 net | 0 |
| Table of Contents, List of Figures, List of Tables, Abbreviations | Regenerate | 0 | 4 |
| Chapter 1: Introduction | Update | 600 | 1 |
| Chapter 2: Literature Review | Light update | 300 | 1 |
| Chapter 3: Methodology | Update + new 3.1.4 | 1,200 | 4 |
| IR Chapter 4: Conclusion | Delete (content reused in 3.5 and Ch 6) | −800 | −3 |
| **Chapter 4: Design and Implementation** | New | 9,000 | 55 |
| **Chapter 5: Result and Discussion** | New | 5,800 | 28 |
| **Chapter 6: Conclusion** | New | 3,200 | 8 |
| References | Extend | n/a | 2 |
| Appendices A–I | Extend | n/a | 10 |
| **Total** |  | **about 19,350** | **about 112** |

Full outline of the report:

- Cover Page
- Declaration of Thesis Confidentiality
- Library Cataloguing Form
- Acknowledgement
- Abstract
- Table of Contents, List of Figures, List of Tables, List of Abbreviations
- Chapter 1: Introduction (1.1–1.11, as in the IR)
- Chapter 2: Literature Review (2.1–2.5, as in the IR, plus 2.4.6 if the stack changed)
- Chapter 3: Methodology
  - 3.1 System Development Methodology (3.1.1–3.1.3 kept; new 3.1.4 Application of the Methodology in Part 2)
  - 3.2 Process Flow Chart
  - 3.3 Data Gathering Design
  - 3.4 Analysis
  - 3.5 Summary of the Investigation Phase (new, replaces IR Chapter 4)
- Chapter 4: Design and Implementation
  - 4.1 Introduction
  - 4.2 Design (architecture, use cases, class, activity, sequence, state, ML pipeline, compliance engine)
  - 4.3 Database Design (4.3.1 ERD, 4.3.2 Database Schema)
  - 4.4 Interface Design
  - 4.5 Test Case Preparation (4.5.1 Introduction, 4.5.1.1 Unit Testing, 4.5.1.2 UAT Preparation)
  - 4.6 Execution (4.6.1 Screenshots, 4.6.2 Sample Codes)
  - 4.7 Summary
- Chapter 5: Result and Discussion
  - 5.0 Introduction
  - 5.1 Unit Testing
  - 5.2 Integration and Automated Testing
  - 5.3 Risk Model Evaluation
  - 5.4 Shariah Compliance Engine Verification
  - 5.5 Non-Functional Testing
  - 5.6 User Acceptance Testing
  - 5.7 Requirements and Objectives Traceability
  - 5.8 Summary
- Chapter 6: Conclusion
  - 6.1 Critical Evaluation
  - 6.2 Limitations
  - 6.3 Recommendations
  - 6.4 Reflections
  - 6.5 Conclusion
- References
- Appendices A–I

## Front matter

Every front-matter page changes from "Investigation Report" to the final report, and three items are new: the confidentiality declaration, the library form, and an abstract that reports results.

| Item | What to do | Source in zip |
| --- | --- | --- |
| Cover page | Use the new template. Replace "INVESTIGATION REPORT" with the final report wording. Keep title, name, TP079406, APD3F2605SE, BSc (Hons) Software Engineering, supervisor, 2nd marker. Add month and year of the due date. | 3.0 Templates / Cover Page and Abstract with SDG (3).docx |
| Declaration of Thesis Confidentiality | Fill in name, passport number, title. Choose Open Access unless the supervisor says otherwise. Sign, then get supervisor signature. | 5.0 Library Forms / Confidentiality Document.docx |
| Library Cataloguing Form | Name, title, abstract, keywords, general subject ("Computer Software" or "Financial Technology"), submission date. | 5.0 Library Forms / Library Cataloguing details.docx |
| Acknowledgement | Keep one page. Remove "his briefing sessions" wording about the 2nd marker if it reads oddly. Add thanks to UAT testers and Semester 2 respondents. Remove future tense ("would be essential"). | Guideline: one page |
| Abstract | Rewrite completely (see below). | Guideline: max. 200 words |
| Table of Contents and lists | Regenerate from Word styles after all chapters are in. Extend List of Abbreviations. | Guideline |

**Abstract rewrite.** The IR abstract is 228 words, puts keywords at the top, and has no SDG line. The template wants one paragraph of at most 200 words, then keywords (max. 6), then the SDG line. Cover these five points in order, about 35 words each:

1. Purpose and area: Shariah-compliant P2P and SME crowdinvesting platform for the Maldives, FinTech domain.
2. Problem: collateral-heavy bank lending, few investment channels, no Shariah-compliant digital option, information asymmetry.
3. Method: adapted Scrum, survey of 36 respondents, Laravel web platform, Python XGBoost scoring service with SHAP explanations, rule-based compliance engine.
4. Results: what was built, the model's holdout AUC, unit-test pass rate, UAT average score.
5. Significance: accessible, transparent alternative financing.

Keywords line (6): Peer-to-Peer Financing, Crowdinvesting, Credit Risk Scoring, Explainable AI, Shariah-Compliant Finance, Laravel.

SDG line: SDG Goal 8: Promote sustained, inclusive and sustainable economic growth, full and productive employment and decent work for all.

**Abbreviations to add:** CI, ERD, IDOR, KYC, RBAC, SQLi, UAT, XSS, plus any library or service names introduced in Chapter 4.

## Changes to IR Chapters 1–3

Chapters 1–3 stay largely as submitted; the work is changing "will" to "was" where it describes the built system, aligning scope and deliverables with what was actually delivered, and adding one new section on how the sprints ran.

**Chapter 1: Introduction (+600 words)**

- 1.1: Change "This investigation report documents the first part" to describe the complete project, both parts.
- 1.5 Scope: Keep the boundaries (simulated wallet, public dataset, no Shariah certification, web only). Add a short note on any scope that changed in development, with the reason. Remove the IR-phase sentence "in the current investigation phase, the scope is strictly limited to secondary research".
- 1.8 Deliverables: Compare each bullet against the delivered system. Mark nothing as delivered that was not built. If a deliverable was dropped or added, say so here and justify it in 6.2.
- 1.10 Overview: Rewrite as "Overview of the Report" covering six chapters, one or two sentences each, naming the key finding of each chapter.
- 1.11 Project Plan: Cover both semesters. Point to the full FYP Gantt chart (Appendix E) and to the release plan in 3.1.4.

**Chapter 2: Literature Review (+300 words)**

- No structural change. The IR closes 2.5 by saying any change to the stack must be justified against the same four criteria (security, clean integration, developer skill, cost). If any choice changed in development (for example Laravel version, Flask vs FastAPI, React vs Blade, Recharts vs Chart.js, deployment target), add **2.4.6 Changes to Technical Choices During Development** with a short table: original choice, final choice, reason, criterion.
- Update Table 7 (operating environment) to the versions actually used.

**Chapter 3: Methodology (+1,200 words)**

- 3.1.3: Keep. Fix the cross-reference to "Section 3.3.4" (the requirements list is 3.4.3).
- **New 3.1.4 Application of the Methodology in Part 2 (about 1,000 words).** This is where the handbook's "Release Plan" lives. Contents:
  - One table of all sprints: sprint number, dates, sprint goal, user stories completed (by FR ID), carried over, supervisor meeting or log sheet number.
  - Release plan: Version 1.0, 2.0, 3.0 and what each contained (the slides ask for this explicitly).
  - Burndown or planned-vs-completed figure built from the sprint records.
  - Two or three paragraphs on how the adaptations held up in practice (solo PO/dev role conflation, daily written check-ins, fixed 2-week sprints, hardening sprints).
- 3.2 Process Flow Chart: Update if Phase 2 ran differently from the IR diagram.
- 3.3 and 3.4: Keep, past tense is already correct.
- **New 3.5 Summary of the Investigation Phase (about 250 words).** Replaces IR Chapter 4. Condense 4.1 into one paragraph and list the 4.2 gaps (model transfer, regulation, Shariah validation, security hardening) as a bridge into Chapter 4. Chapter 6 reports which gaps were closed.

**IR Chapter 4: Conclusion (delete)**

Remove the chapter heading so numbering flows into the new Chapter 4. Its achievements text feeds 3.5 and 6.1; its gaps text feeds 3.5 and 6.2.

## Chapter 4: Design and Implementation (about 9,000 words, 55 pages)

Chapter 4 shows how the requirements in Table 13 became a working system: the as-built design, the database, the interfaces, the prepared tests, then screenshots and code. Use object-oriented diagrams (use case, class, activity, sequence), since the IR committed to an MVC Laravel application. Draw everything in draw.io (the tool named in the zip's TOOLS.txt) from the final code, not from the IR's conceptual design.

| Section | Content | Prose words | Figures and tables |
| --- | --- | --- | --- |
| 4.1 Introduction | Core features and elements, paragraph by paragraph (1–2 pages, per the slides): three portals, campaign lifecycle, wallet ledger, crowdinvesting, scoring service, compliance engine, notifications, admin governance. | 500 | 0 |
| 4.2.1 System Architecture | As-built architecture vs IR Figure 6. Laravel ↔ Flask REST contract: request and response JSON (score, grade, ranked SHAP factors, model version). Fallback when the scoring service is down (campaign held as pending scoring). Deployment diagram. | 700 | Component diagram, deployment diagram, API contract table |
| 4.2.2 Use Case Diagram and Specifications | One overall diagram (Borrower/SME, Investor, Administrator, Scoring Service as a system actor). Specifications for 8–10 key use cases. | 1,000 | 1 diagram, 8–10 spec tables |
| 4.2.3 Class Diagram | Domain model with attributes, methods and multiplicities. Separate service classes (compliance, pledge, repayment distribution, scoring client). | 300 | 1–2 diagrams |
| 4.2.4 Activity Diagrams | Four flows with swimlanes: financing request to listing; pledge and all-or-nothing funding; repayment and pro-rata distribution; Shariah validation. | 400 | 4 diagrams |
| 4.2.5 Sequence Diagrams | Submit request, then score, then admin approval; pledge inside a DB transaction; repayment distribution; scoring service unavailable. | 400 | 4 diagrams |
| 4.2.6 Campaign State Diagram | Draft, pending scoring, pending review, live, funded or failed, disbursed, repaying, completed or defaulted. | 150 | 1 diagram |
| 4.2.7 Risk Scoring Pipeline Design | Dataset and filtering, feature groups (application, capacity, history, stability), leakage exclusions, preprocessing, imbalance handling, model comparison protocol, grade band cut-offs (A–E), SHAP-to-plain-language mapping, model versioning. Design only; results go in 5.3. | 800 | Updated pipeline figure, feature table, phrase-mapping table |
| 4.2.8 Shariah Compliance Engine Design | Rule table: rule ID, check, applies to (Murabahah, Mudarabah), enforcement point (creation, pledge, repayment), error shown. Label as not a Shariah certification. | 400 | Rule table |
| 4.3.1 ERD | Crow's-foot ERD from the final migrations. | 150 | 1 diagram |
| 4.3.2 Database Schema | One table per database table: field, type, size, key, null, description. Use the zip's schema sample format. Group by module. | 250 | 15–20 small tables |
| 4.4 Interface Design | Navigation map per role, then wireframes or storyboard for the key screens. Design system notes: risk grade colours, contrast, mobile breakpoints. | 600 | Navigation map + 10–12 wireframes |
| 4.5.1 Introduction | Testing methods used and why: unit, feature/integration, ML evaluation, UAT, security, cross-browser (½–1 page per template). | 400 | 0 |
| 4.5.1.1 Unit Testing | Test plan per program with Expected column filled and Actual/Result left blank (template format: TC no., inputs, expected, actual, result). | 200 | One table per program |
| 4.5.1.2 UAT Preparation | Blank UAT form (tester name, job position, date, start/end time, criteria scored 0–5, feedback, developer response). Who the testers will be and why. | 150 | 1 form |
| 4.6.1 Screenshots | Every important screen, two per page, each with a 4–5 line description (about 55 words). | 1,500 | 25–30 screenshots |
| 4.6.2 Sample Codes | At least three programs (slides); plan for eight. Each: file name heading, snippet, 4–5 line explanation. | 1,000 | 8 code figures |
| 4.7 Summary | What the chapter showed and the link to Chapter 5. | 200 | 0 |
| **Total** |  | **9,100** |  |

These budgets count prose only. Use case specifications, the database schema and test plans add roughly 3,000 more words to Word's count; that is the main reason to check the limit with the supervisor.

**Use case specifications to write (pick 8–10):** Register and submit KYC; Create financing request (conventional or Shariah); Score financing request; Review and approve campaign; Browse and filter campaigns; Pledge to campaign; Disburse funded campaign; Make repayment; Distribute returns pro rata; Configure compliance rules. Each spec: ID, name, actors, preconditions, main flow, alternative flows, postconditions, linked FR ID.

**Screens to capture for 4.6.1, by role:**

- Shared: landing page, register, login, forgot password, onboarding/education page (FR12).
- Borrower: dashboard, KYC upload, create request (conventional), create request (Shariah, with a blocked interest field), risk score and explanation view, funding progress, repayment schedule, wallet.
- Investor: dashboard/portfolio, marketplace with filters, Shariah-only filter on, campaign detail with grade and SHAP factors, pledge confirmation, returns history, notifications.
- Admin: user verification queue, campaign review with risk annotation, compliance rule settings, platform reports, audit log.
- Mobile: two or three responsive views (NFR2).

**Sample code to include in 4.6.2:**

1. Role-based access: route middleware or policies (FR1, NFR1).
2. Financing request controller with server-side validation (FR10).
3. Shariah compliance service: one Murabahah and one Mudarabah rule (FR8).
4. Pledge service: DB transaction, row locking, all-or-nothing funding target (FR6).
5. Repayment distribution: pro-rata calculation and ledger entries (FR11, Objective 4).
6. Laravel scoring client with timeout and pending-scoring fallback.
7. Flask /score endpoint returning score, grade and SHAP factors (FR4, FR5).
8. Training pipeline excerpt: stratified CV, imbalance handling inside folds, grade banding.

Longer listings go to Appendix F; keep snippets in the chapter under about 25 lines each.

## Chapter 5: Result and Discussion (about 5,750 words, 28 pages)

Chapter 5 proves the system works and that each objective in Table 1 was met, using test results, model metrics and user feedback. The template only names unit testing and UAT; the extra sections below (model evaluation, compliance verification, non-functional testing, traceability) are where Objectives 2–4 get their evidence, and they map to the top marking band's "useful and well organized evaluation of implementation and testing".

| Section | Content | Prose words | Figures and tables |
| --- | --- | --- | --- |
| 5.0 Introduction | Testing strategy recap and how results are reported (2–3 paragraphs). | 250 | 0 |
| 5.1 Unit Testing | The 4.5.1.1 plans with Actual and Result filled in. Keep failed cases and their retests (template shows TC1 Failed, then TC1-1 Successful): failures and fixes are evidence, not embarrassment. Short discussion per module of what failed and why. | 1,100 | One table per program |
| 5.2 Integration and Automated Testing | Feature tests run (count, pass rate), the end-to-end REST test between Laravel and Flask, CI runs on GitHub Actions if used. | 350 | 1 summary table, 1 CI screenshot |
| 5.3 Risk Model Evaluation | Cross-validated AUC, F1 and recall for logistic regression, random forest and XGBoost; class-weighting vs SMOTE comparison; final holdout result; confusion matrix at the chosen threshold; ROC curve; default rate per grade A–E (should rise steadily from A to E); global SHAP summary and whether the top drivers make economic sense; one worked per-application explanation as an investor sees it. | 1,400 | Comparison table, ROC chart, confusion matrix, grade-band chart, SHAP summary |
| 5.4 Shariah Compliance Engine Verification | Test matrix: each rule from 4.2.8, valid and invalid inputs, expected block or pass, actual result. Proves Objective 3's measure: a Shariah request cannot carry an interest-bearing structure. | 350 | 1 matrix |
| 5.5 Non-Functional Testing | Security checklist against OWASP risks relevant here (CSRF, XSS, SQL injection, broken access control between roles, file upload, password hashing); responsive and cross-browser checks on Chrome, Edge, Firefox and mobile; scoring latency. | 550 | Security table, browser matrix |
| 5.6 User Acceptance Testing | At least 3 real target users, not friends: ideally one borrower or SME owner, one investor, one finance or banking professional acting as admin. One completed form per tester with scores, comments and the developer's action taken. Then a short comparison across testers. | 900 | 3+ UAT forms, 1 score summary chart |
| 5.7 Requirements and Objectives Traceability | Table: FR1–FR14 and NFR1–NFR4 against implementing feature, test case IDs, result. Then Objectives 1–5 against the "How achievement will be measured" column of IR Table 1, with the evidence and verdict (met, partly met). | 550 | 2 tables |
| 5.8 Summary | Overall results and the bridge to Chapter 6 (2–3 paragraphs). | 300 | 0 |
| **Total** |  | **5,750** |  |

**Unit-test programs to cover (handbook: all programs, very detailed):** registration, login, password reset, KYC upload, financing request (conventional), financing request (Shariah), scoring client and fallback, campaign approval, marketplace filter, pledge, funding close or failure, disbursement, repayment, return distribution, wallet ledger balance, role access, compliance rule settings, reports. Put the four highest-risk ones (pledge, repayment distribution, Shariah request, role access) in full in the chapter and the rest in Appendix I if space runs short.

**UAT form criteria:** use the slide version's six criteria (User Interface, Meeting Objectives, Security, Bug-free, Input Validation, Easy to Use) scored 0–5, since it covers more than the template's five. Record real names or pseudonyms consistently, job position, date and times.

## Chapter 6: Conclusion (about 3,200 words, 8 pages)

Chapter 6 judges the project honestly, and it carries marks out of proportion to its length: every band of the marking criteria asks for critical appraisal of both the product and the process, plus skills developed. The template gives three sections; the slides and handbook add reflections, so 6.4 covers those.

| Section | Content | Prose words |
| --- | --- | --- |
| 6.1 Critical Evaluation | Achievement against each of Objectives 1–5, citing evidence from Chapter 5 rather than restating it. Contribution to Maldivian SMEs, investors, faith-sensitive users and SDG 8. Strengths: the separate scoring service, explainability layer, enforced compliance rules, ledger integrity. Which IR gaps (from 3.5) were closed. | 1,100 |
| 6.2 Limitations | Model trained on non-Maldivian data; simulated wallet, no real payments or licensing; compliance engine not certified by a Shariah board; small, skewed survey with only two SME respondents; UAT with a handful of testers; solo developer; any deliverable from 1.8 not fully built. | 600 |
| 6.3 Recommendations | Recalibrate on local data as the platform collects repayment history; payment gateway and MMA/CMDA licensing path; Shariah supervisory board review; native mobile app; Dhivehi interface; penetration testing and load testing; secondary market for investor exits. Order by impact. | 600 |
| 6.4 Reflections | From the slides: the main computational challenge (likely concurrency-safe pledging or explainable scoring); what you would do differently with the time again; how the adapted solo Scrum worked in practice; skills developed (Laravel at scale, ML evaluation, writing). Use "the developer", never "I". | 650 |
| 6.5 Conclusion | Did the system solve the compound problem from 1.2? One closing paragraph. | 250 |
| **Total** |  | **3,200** |

Write 6.2 and 6.4 with specific incidents from the sprint reports (a bug that took a week, a design that was reversed, a supervisor comment that changed direction). Specific, candid detail is what separates the 75–100% band from the 65–74% band.

## References and appendices

Keep APA 7th edition throughout. The 2023 template asks for APA; the older slides say Harvard, but the template is newer and the IR already uses APA. Every source in the list must be cited in the text and the reverse.

**References to add for Chapters 4–6** (journals and books preferred; the template discourages websites):

- UML and design: Fowler, *UML Distilled*; Sommerville and Pressman (already cited) for architecture and testing.
- Testing: Myers, Sandler and Badgett, *The Art of Software Testing*; ISO/IEC 25010 for quality attributes.
- Security: OWASP Top 10 (2021); OWASP Application Security Verification Standard.
- ML: Lemaître, Nogueira and Aridas (2017) for imbalanced-learn; Chen and Guestrin (2016), Lundberg and Lee (2017), Fawcett (2006), Pedregosa et al. (2011), already cited; the dataset's source page.
- Framework documentation (Laravel, Flask, React, Tailwind) only where a specific feature is described.

**Appendices.** The template fixes letters A–G; this re-letters two IR appendices, so update the in-text pointers in 1.11 (Gantt chart) and 3.4.1 (respondent profile).

| Appendix | Content | Change from IR |
| --- | --- | --- |
| A: PPF | Project Proposal Form | Same (IR Appendix A) |
| B: Ethics Form | Fast-Track form | Same (IR Appendix B) |
| C: Log Sheets | All 6 signed log sheets (3 from IR, 3 from Semester 2) | Add 3 |
| D: Poster | A3 colour poster: APU logo, title, name, TP number, programme, supervisor and 2nd marker; introduction, problem, objectives, methodology, screenshots, conclusion | New |
| E: Gantt Chart | Whole FYP, both semesters, detailed (slides) | Extend IR Appendix D |
| F: Sample Code Implementation | Longer listings behind the Chapter 4 snippets | New |
| G: Respondent Demographic Profile | Survey profile table | Move from IR Appendix E |
| H: UAT Evidence | Signed or completed UAT forms, tester consent if collected | New |
| I: Additional Unit Test Cases | Overflow from 5.1, only if the page limit forces it | New, optional |

If you also completed a Project Specification Form, the slides list it with the appendices; add it after the PPF.

## Formatting and submission checklist

The Moodle submission is three items (report PDF, source code, 5–7 minute video) named to the Semester 2 pattern; the hardcopy folder in the zip is labelled "IGNORE-IT", so confirm with the FYP office whether hardbound copies and CDs still apply before paying for binding.

**Document formatting**

- [ ] Times New Roman 12, 1.5 line spacing, chapters, headings and pages numbered sequentially
- [ ] A4, left margin 40–50 mm, other margins 15–20 mm
- [ ] Header: your name on the left, TP079406 on the right
- [ ] Footer: page number on the left, "Asia Pacific University of Technology & Innovation" on the right
- [ ] Third person throughout ("the developer"), no "I"
- [ ] Every figure and table numbered, captioned, and referred to in the text before it appears
- [ ] Two screenshots per page in 4.6.1
- [ ] Table of Contents, List of Figures, List of Tables regenerated last
- [ ] Turnitin similarity check run on the final document

**Moodle submission (names follow the zip's Semester 2 pattern)**

- [ ] Report PDF: MR\_AHMED\_ANAAN\_NAJEEB\_TP079406\_APD3F2605SE\_FYP\_DOC
- [ ] Source code (Laravel app, Flask service, model files, database dump): MR\_AHMED\_ANAAN\_NAJEEB\_TP079406\_APD3F2605SE\_FYP\_SOURCE\_CODE
- [ ] 5–7 minute screen-capture video: MR\_AHMED\_ANAAN\_NAJEEB\_TP079406\_APD3F2605SE\_FYP\_VIDEO

**Physical submission (confirm it still applies)**

- [ ] Soft-bound copy with 2 printed Provisional FYP Result Sheets attached loose, name, TP number, intake, title, supervisor and 2nd marker filled in
- [ ] Hard-bound copy, dark blue cover; spine: full title on the left, full name and (TP079406) on the right
- [ ] 2 CDs if required ("FYP Department copy", "Library copy"), each with folders: Final Document, Final System, FYP in Video Form, FYP Poster, Turnitin Report, Library Forms
- [ ] A3 colour poster folded into the soft-bound copy

**Presentation (about 60 minutes)**

- [ ] 20 minutes of slides, no more than 15 slides, 5 words by 5 lines where possible
- [ ] 25 minutes of live demo, tested on the presentation machine beforehand
- [ ] 10 minutes of Q&A on the documentation
- [ ] Slide order from the zip's sample: title, problem, aim and objectives, target users and functions, domain research, similar systems, technical research, primary research, design, implementation (max. 5 screenshots), testing, problems and limitations, future enhancements, conclusion, Q&A

## IR corrections and inputs needed

The IR has about a dozen small errors worth fixing while it is open, one of which is a wrong attribution a marker could notice.

| Location | Error | Fix |
| --- | --- | --- |
| 2.4.3 | imbalanced-learn is attributed to Brown and Mues (2012) | Lemaître, Nogueira and Aridas (2017); keep Brown and Mues for the imbalance problem itself |
| 2.4.3 | "Pedgrosa et al., 2011" | Pedregosa |
| 2.4.3, 4.1 | "Emeketer" | Emekter (as spelled in 1.2) |
| 1.2 | "Akelof (1970)" | Akerlof |
| 1.2 | "International Monetary Fund (IMD)"; "load documentation" | IMF; loan documentation |
| 1.5 | Refers to "Table 1.1" | Table 1 |
| 1.8.1, Table 1 | "Shriah"; "convention or Shriah-compliant mode" | Shariah; conventional |
| 1.9 | "may fifer" | differ |
| 2.2.5 heading and TOC | "Shariah-Complaint" | Compliant |
| 3.1.2 | "scop creep", "nay changes" | scope creep, any changes |
| 3.1.3 | Requirements list cited as Section 3.3.4 | 3.4.3 |
| Abstract | 228 words, keywords above the text, no SDG line | See Front matter |

**What to include in the development reports zip.** These map straight onto Chapters 3.1.4, 4, 5 and 6, so the more of this the reports carry, the less will need to be reconstructed:

- Sprint records: dates, goals, stories done and carried over, retrospective notes, supervisor feedback per meeting
- Final stack and versions (Laravel, PHP, Python, Flask or other, React, Tailwind, MySQL, chart library), and any change from the IR with the reason
- Database migrations or a schema dump (for the ERD and schema tables)
- Route list (`php artisan route:list`) and the main controllers, services and models
- The Flask service code and the training notebook or script
- Model results: dataset used and size, CV scores per model, holdout metrics, confusion matrix, grade cut-offs, default rate per grade, SHAP outputs
- Compliance rules as implemented
- Test output: PHPUnit or Pest results, any Python tests, CI logs
- Screenshots of every screen (or a running deployment I can describe from)
- UAT details: tester roles, dates, scores, comments, what you changed afterwards
- Bugs and incidents worth discussing in 6.2 and 6.4
- Semester 2 log sheets 4–6 and the poster, if done

Once those arrive, the next step is drafting Chapter 4 section by section, starting with the diagrams, since Chapters 5 and 6 cite them.
