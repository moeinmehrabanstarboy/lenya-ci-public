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

### 1405 salary income tax — verification still required

A copy of a 1405 tax circular was located on a non-governmental host. The copy appears to reference an annual exemption and progressive rates, but the original file was not retrieved from an official tax authority host in this review. Therefore, its amounts, categories, effective date and interaction with the current budget law are not treated as verified inputs.

Primary authority sources to check before activation:

- https://intamedia.ir
- https://tax.gov.ir

Do not copy the rates from the secondary-hosted document into an active rule set. An independent reviewer must verify the original official document, every bracket/ceiling, the effective period, special employment categories, and whether later amendments or instructions supersede it.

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
