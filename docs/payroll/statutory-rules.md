# Payroll statutory rules — source register and activation gates

## Purpose

This document records which legal inputs the payroll engine can safely rely on and which inputs must remain inactive until the original, applicable authority text has been verified. It is an engineering source register, not a legal opinion.

The application must never manufacture statutory rates, ceilings, exemptions, work-hour divisors, leave deductions, or special-category treatment from an example, a secondary article, or an earlier year's circular.

## Current implementation boundary

The payroll rule-set lifecycle currently supports:

- Income-tax rule sets with progressive brackets and either period or year-to-date basis.
- Social-insurance rule sets with employee/employer rates, taxable/insurable base switches, and an optional insurable ceiling.
- Draft creation, source reference, source document date, source URL, effective interval, independent reviewer, immutable activation, and overlap prevention.
- The calculation resolver requires one active income-tax set and one active social-insurance set for the whole payroll period. A rule change inside the period blocks calculation.
- Year-to-date tax calculation requires the current-period taxable income and the tax already withheld in earlier periods to be explicitly supplied. Zero must be explicit; it is not inferred.
- Unsupported or misspelled rule keys are rejected instead of being silently ignored.
- The rule creator cannot activate the same rule set. The service and database trigger both enforce this separation of duties.

No 1405 statutory tax or insurance rate is currently treated as verified for activation by this source register. Existing draft/example values are not legal defaults.

## Sources reviewed

### Labour Code framework

The ILO EPLEX Iran country profile for 2026 identifies the Labour Code of 20 November 1990 as amended in 2023 and describes material scope and exceptions, including special treatment for agriculture, public servants and certain family workplaces:

- https://eplex.ilo.org/en/country-detail?code=IRN&yr=2026

The ILO NATLEX national legislation register identifies the Labour Code as a national law and provides the bibliographic record:

- https://www.ilo.org/dyn/natlex/natlex4.detail?p_isn=21843

These sources establish that time/payroll policy must consider the applicable employment regime and amendments. They are not, by themselves, a complete payroll calculation table.

### 1405 wage and Social Security insurance — primary publication located

The Social Security Organization's official portal now exposes the 1405 wage/insurance publication page:

- Official page: https://tamin.ir/news/item/197716
- Article title: «دستمزد مبنای کسر حق‌بیمه سال 1405»
- Publication date shown by the portal: 1405/02/08; updated 1405/02/10; article code 197716.
- The official page lists three attachments: the principal wage-base circular (`https://tamin.ir/file/file/726293`), the fixed daily wage tables (`https://tamin.ir/file/file/726824`), and the activity guide for fixed-wage occupations (`https://tamin.ir/file/file/726823`).

The two annexes below are readable from the official Tamin host:

- `726824`: 207-page fixed daily wage table. Its pages distinguish activity/occupation codes and, in places, city population bands. It is not a universal wage table.
- `726823`: 17-page guide/index of activities subject to fixed wages. It maps activity types to the corresponding table pages; for example, food/restaurant-related activities and other specific occupations appear as separate categories.

The principal circular attachment `726293` is linked from the official page but its file endpoint could not be retrieved by the current research tool. The official page and its two official annexes therefore establish a valid primary-source trail, but do not by themselves complete independent verification of every general wage, insurance rate, employer category, ceiling, exception or effective-date rule. The 207-page fixed-wage table must only be used for a correctly matched listed activity/occupation and its applicable population band; never generalize a row to all employees or all business verticals.

An official Tamin Media publication also references the general 1405 minimum-wage circular, but the payroll implementation still requires the complete signed circular and its legally applicable terms to be checked against the Ministry of Labour source. Keep all unreviewed rates inactive. No figure from a secondary copy or a partial attachment is authorized as a production default.

Primary references:

- https://tamin.ir/news/item/197716
- https://tamin.ir/file/file/726824
- https://tamin.ir/file/file/726823
- Principal circular link listed on the official portal: https://tamin.ir/file/file/726293 (file retrieval not available in this review).

### 1405 salary income tax — circular copy located; official-host verification pending

A copy hosted on a third-party domain was retrieved. Its extracted first page identifies itself as circular **200/100/5**, dated **1405/01/31**, and its heading/letterhead identifies the National Tax Administration. However, a contemporaneous secondary news report about a circular of the same date refers to its number as **200/1005/ص**. This identifier discrepancy has not been resolved against an authority-hosted signed original. The PDF copy also lists `www.intamedia.ir` in its letterhead/footer, but the retrieved bytes are hosted on a third-party domain rather than the authority's own host:

- Retrieved copy (third-party host; not an authoritative download location): https://taxiniran.com/wp-content/uploads/2026/09/بخشنامه-احکام-مالیاتی-قانون-بودجه-سال-۱۴۰۵-کل-کشور.pdf
- Issuing authority's portal: https://intamedia.ir
- Tax Administration portal: https://tax.gov.ir
- Circular number/date visible in the third-party copy: `200/100/5`, `1405/01/31`.
- Secondary news report for the same date refers to the circular number as `200/1005/ص`; this does not resolve the primary-source discrepancy.
- Research note: neither the third-party PDF copy nor secondary reporting qualifies as authority-hosted verification. Do not treat the circular identifier or its figures as production-verified until the signed authority-hosted source and amendments are obtained.

The copy states the following annual salary-income tax thresholds and marginal rates, in **million rials**:

| Annual taxable salary band | Marginal rate |
|---|---:|
| Up to 4,800 million rials | Exempt |
| Above 4,800 to 9,600 million rials | 10% |
| Above 9,600 to 12,000 million rials | 15% |
| Above 12,000 to 14,400 million rials | 20% |
| Above 14,400 to 16,800 million rials | 25% |
| Above 16,800 million rials | 30% |

The circular copy also lists a separate 10% rate for academic faculty at universities and educational/research institutions and for judges. That special category must not be generalized to ordinary employees.

For currency interpretation, the exemption is 4,800,000,000 rials, equivalent to 480,000,000 tomans (10 rials = 1 toman). These are annual thresholds. The payroll engine must not treat the annual bands as monthly thresholds or silently assume twelve equal payroll periods.

**Activation remains blocked.** The copy's text is useful evidence for a draft source record, but its third-party hosting does not establish that the retrieved bytes are the authoritative signed circular or that no later amendment supersedes it. Do not copy these values into an active production rule set until the same circular and all applicable amendments are obtained from an official authority source, independently checked against the enacted 1405 Budget Law, and reviewed by a person other than the rule-set creator. Validate all special employment categories and the treatment of included payments before activation.

The general annual tax brackets are therefore identified for review, not approved as production payroll defaults. No 1405 income-tax rule set has been activated by this work.

## Work-time, leave, overtime and partial-period calculation

The application can record and approve attendance, absence, leave and overtime entries. It deliberately blocks payroll calculation when an approved absence, leave or overtime entry exists because a versioned, reviewed remuneration policy has not yet been established.

The following must not be guessed or inferred from the cheque/finance working calendar:

- employee work schedule, weekly rest days, shift pattern and work category;
- standard monthly/hourly wage divisor for each employment arrangement;
- treatment of overtime, night work, work on weekly rest days and exceptional overtime;
- treatment of annual, sick, unpaid, maternity, pilgrimage and other leave;
- absence and unpaid-leave deduction basis;
- proration for a hire, termination, contract change or unpaid interval inside a payroll period;
- minimum payable time for a daily-rate attendance day and the treatment of partial days. Daily-rate payroll calculation is currently blocked because a one-minute attendance entry must not be interpreted as a full payable day without an independently reviewed threshold/policy;
- hazardous/underground, agricultural, shift-work, seasonal and other special regimes.

The financial working calendar is for financial due-date operations. It is not an employee attendance calendar and must not be reused to derive wage denominators.

Before enabling these calculations, add a versioned, Workspace/employee-applicable work-time policy with the same source evidence, effective-date, independent-review and immutability protections as statutory tax/insurance rules. The policy must define each calculation input explicitly and store a snapshot/hash with each payslip. Until then, fail closed and require the payroll operator to resolve or reject entries with an auditable reason; do not produce a plausible-looking but unsupported payslip.

## Activation checklist

Before a statutory rule can be activated, the reviewer must verify:

1. Original issuing authority and official source URL.
2. Circular/law number and publication date.
3. Effective start and end dates, including amendments or superseding instructions.
4. Applicable employee, employer, industry and employment categories.
5. Amounts, brackets, percentages, ceilings, bases and exemptions exactly as published.
6. Rounding/precision and unit/currency interpretation.
7. Whether the rule is monthly, annual, period-to-date or cumulative year-to-date.
8. Test vectors independently recalculated from the original source.
9. Reviewer is different from the creator.
10. No overlap with another active rule set of the same type.

A new source or changed interpretation must create a new draft version. Never edit an active rule set or change an issued payslip in place; use the payroll correction/reversal process.

## Outstanding owner/legal gates

- Retrieve and verify the original 1405 minimum-wage and Social Security circulars and all relevant fixed-wage annexes.
- Retrieve and verify the original 1405 salary-tax circular and amendments.
- Confirm the applicable worker categories and employer regimes for each supported vertical.
- Approve the rules for attendance, leave, overtime, night work, weekly rest and partial periods.
- Approve the source, rate, effective-date and evidence for any additional currency/FX policy used by payroll.

The absence of these inputs is a release gate for calculations affected by them, not permission to insert guessed defaults.


## 1405 official-source verification checkpoint — 2026-12-11

- Located the Social Security Organization's official publication index for the 1405 wage basis: https://tamin.ir/news/item/197716
- The official index identifies the publication date as 1405/02/08, an update on 1405/02/10, and links the wage-basis circular PDF plus the separate fixed-wage activity schedules.
- The official page is evidence that the source documents exist, but the linked PDF endpoint was not retrievable in the current research environment. A third-party reproduction or news summary is not accepted as a substitute for inspecting the signed official circular and its annexes.
- Status remains **source located / contents not independently verified**. Do not activate 1405 insurance values, fixed-wage categories, or payroll calculations from the index page alone.
- The official Ministry of Labour source for the underlying minimum-wage circular could not be retrieved during this checkpoint. The official tax-authority source for 1405 salary-tax brackets and amendments was also not located. Those values remain inactive.
- Next evidence required: obtain the signed official PDF and all amendments directly from the issuing authority; verify document number, effective date, scope, tables, exceptions and calculation examples; then create immutable versioned rule sets and independently reviewed test vectors.
