# DRAFT — Privacy notice for Atok MDRRMO system

**Status: Not approved for operational use.** This draft is for review by the Municipality of Atok's Data Protection Officer or designated privacy lead. Complete every bracketed item, confirm the actual deployment and processing, and obtain municipal approval before showing it as the final notice or collecting operational records. This draft is not a legal determination or a claim of compliance with Republic Act No. 10173.

## Who is responsible

The personal information controller is **[confirm the responsible municipal office / legal entity]**. For questions or requests concerning personal information, contact **[approved office contact, address, email and telephone]**. Data Protection Officer: **[name/office and approved contact details]**.

## Information the system may record

Depending on the workflow, authorized staff or a signed-in resident may submit or record:

- names, contact details, account identifiers and household/address information;
- incident source, reporter contact, written location or landmark, optional coordinates, narrative, incident and occurrence/office-received times, and optional incident photographs;
- household member names and optional age as recorded on a stated date and optional sex value;
- evacuation center, arrival/departure history, and for walk-ins the selected arrival category and optional contact, age/date and sex;
- SitRep observations, relief goods and quantities, receipt receiver, issue-time household/address/family-size snapshots, distribution location, and a staff-recorded eligibility basis;
- staff account and action-history information needed to administer and audit system workflows.

Unknown demographic values should remain unrecorded rather than guessed. Relief eligibility remains a staff decision. The system currently provides a paper signature/thumbmark area on the relief receipt; it does not store receipt-proof photos. Paper forms may still contain personal information and require an approved handling and disposal procedure.

## Why information is used

The proposed purposes are to receive and manage disaster incident reports, coordinate response, account for evacuation arrivals, prepare situational reports, manage relief inventory and distributions, communicate relevant notices, and maintain necessary operational history. The municipality must confirm the lawful basis, necessity, proportionality and approved purposes for each data category, especially health/vulnerability details, location data, photographs and household demographics.

## Who can access it

The current application has staff and resident roles. Staff pages contain operational household, incident, evacuation, inventory and reporting information. Residents can submit incidents and access their own permitted records. Authenticated community maps intentionally expose a limited set of eligible mapped incidents and open centers; staff maps can also display household points. The municipality must approve this access model, including who is authorized as staff, how accounts are issued/deactivated, and whether any other role is required.

Do not place demographic or medical details in public announcements, community-map responses or resident-facing pages. Review every PDF and export for appropriate access before operational release.

## External services and connectivity

Map tiles and place/address lookup use external OpenStreetMap/Photon services when requested. A place-search query may be sent to Photon; map tile requests expose ordinary connection metadata to the tile service. Do not send resident names, incident narratives, contact details or other personal information in a place-search query. PAGASA pages are fetched for the weather display. Review the applicable third-party terms and privacy disclosures before deployment.

The application does not currently provide offline synchronization. If the application server cannot be reached, staff may use a pre-printed worksheet and the office's approved radio/paper procedure, then enter the report later while preserving the office-received time. The paper record must be protected and disposed of under the municipality's approved procedure.

## Retention, sharing and data-subject requests

- Approved retention period for each record type: **[to be decided by the municipal records custodian and privacy lead]**.
- Secure disposal procedure and responsibility: **[to be completed]**.
- Approved disclosures, service providers or inter-office sharing: **[to be confirmed]**.
- Procedure for access, correction, objection, erasure or other applicable requests: **[approved process and contact]**.
- Breach reporting and incident response contact: **[approved process and contact]**.

Do not use indefinite retention as an assumed default. Preserve records only as authorized by the municipality's approved records schedule and applicable requirements.

## Safeguards and release checks

The application uses role checks, authenticated sessions, prepared database queries and access-controlled record pages. These are technical safeguards, not proof that the full deployment satisfies legal requirements. Before release, the municipality should review the hosting/network setup, account controls, backups, encryption in transit and at rest as applicable, audit/incident handling, paper fallback, vendor terms, access to exports and disposal arrangements.

**Approval record:** Reviewed by **[name/role]** on **[date]**. Approved version **[identifier]**. Municipal approval/sign-off **[record]**.
