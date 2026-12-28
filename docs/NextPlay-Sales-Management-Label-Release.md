# Sales Management module label

Renamed the admin sidebar group, page titles, breadcrumbs, and invoice readiness fallback from Direct Sales to Sales Management. The Direct Sales Orders sub-menu and source attribution still identify direct-invoice orders. No routes, permission codes, payment logic, CSS, compiled assets, records or schema changed. Based on NextPlay-Artwork-Approval-Conversation-Full.zip.

QA: all six focused route and record presentation tests passed (112 assertions), including seven existing Sales Management page routes and the linked orders route. No provider calls or deployment. No migration or frontend rebuild required; clear Laravel view cache after the update.
