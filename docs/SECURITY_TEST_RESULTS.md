# ParcelTrack Lite security test cases

Run on 27 November 2026 using PHP 8.4 and MySQL 8.4 with disposable databases and fake data. The tables document security and integration cases for the submission. The automated totals also include validation variants and repeat checks.

| Module | Owner | Automated checks |
| --- | --- | --- |
| M1 · Login and user management | Almaqdi (302668) | 29 passed; storage and audit checks passed |
| M2 · Parcel registration and public tracking | Mahi Abdullah Al (297176) | 94 passed |
| M3 · Delivery and Admin dashboard | Zhouxingchen (297164) | 62 passed |

## M1 · Login and user management

| Input or action | Expected result | Actual result |
| --- | --- | --- |
| Sign in with valid Seller, Admin, and Rider credentials | Show the correct role after login | Each role signed in successfully. The Seller session ID changed on login. |
| Submit a password under the 10-character minimum | Return a validation error | A 9-character password and a six-character Unicode password were rejected. |
| Sign up as a Seller while supplying an Admin role field | Create a Seller account | The account signed in as Seller. Admin user management returned HTTP 403. |
| Submit login without a CSRF token | Deny the request | HTTP 403. |
| Submit SQL metacharacters in the email field with an invalid password | Deny login with the regular error message | The app reported “Invalid email or password.” |
| Change the password, then use the old password or another previous session | Reject both and accept the new password | The old password was denied. The previous session went to login. The new password worked. |
| Disable a signed-in Rider as Admin | Invalidate the session and prevent sign-in | The existing session was redirected to login and a later login was denied. |
| Repeat failed sign-ins, then use a new cookie jar | Apply the database-backed limit | Limited requests returned HTTP 429 in both cookie jars. |
| Inspect test account hashes and audit events | Passwords are hashed and login and account changes are recorded | Bcrypt hashes and the required audit events were present. |

## M2 · Parcel registration and public tracking

| Input or action | Expected result | Actual result |
| --- | --- | --- |
| Submit valid recipient details and weight as a Seller | Create a Registered parcel and matching history entry | HTTP 303 to the detail page. The parcel and history entry used the correct Seller ID. |
| Open another Seller's parcel or search using another Seller's recipient name | Keep the other Seller's parcel private | The direct request returned HTTP 404. Search stayed scoped to the signed-in Seller. |
| Open Seller parcel pages as an Admin or Rider | Reject access to Seller-specific routes | Each protected route returned HTTP 403 for both roles. |
| Submit script markup in a recipient address | Display the saved address as text | The stored address was escaped in the Seller's detail page. |
| Use SQL metacharacters and wildcards in search | Keep matching scoped and preserve the tables | Searches stayed scoped to the Seller; subsequent parcel queries still worked. |
| Generate 20,000 tracking numbers | Match the required format with no duplicates in the sample | All 20,000 were unique and matched the format. Each position used all 32 symbols. |
| Look up a valid tracking number while signed out | Show status and timestamp history and omit private details | HTTP 200 with history. Recipient name, phone, and address were absent. |
| Look up many valid or unknown numbers from one IP | Apply lookup and miss limits | Additional requests returned HTTP 429 after the respective limit. |
| Use an intentionally invalid database password for the tracking page | Show a generic error to the visitor | HTTP 500 with the generic unavailable message and no database error details. |
| Assign a Seller's M2 parcel using the M3 Admin page | Update the Seller list, Rider list, and public history | The Seller list showed Assigned, the Rider saw the parcel, and public history showed Registered then Assigned. |

## M3 · Delivery and Admin dashboard

| Input or action | Expected result | Actual result |
| --- | --- | --- |
| Assign a parcel as Admin while selecting a Seller as the Rider | Reject the assignment | HTTP 404. |
| Assign a parcel to an active Rider as Admin | Write assignment, history, and audit event | HTTP 303. The parcel, history row, and audit event matched the assignment. |
| Open a parcel belonging to a different Rider | Reject both reads and updates | Both requests returned HTTP 404. |
| Open any parcel through the Admin list, then try the same detail route as a Seller | Admin can read details; Seller is denied | The Admin saw the address without a Rider update form. The Seller received HTTP 403. |
| Move Assigned to Out for Delivery without a photo | Accept dispatch and create a history row without proof | HTTP 303. The dispatch row had a null proof path. |
| Submit a Delivered or Failed outcome without a photo | Reject the outcome | Both requests returned HTTP 400. |
| Upload a disguised script, oversized file, or mismatched image type | Reject each file and preserve status | Each request returned HTTP 400. No rejected proof was stored. |
| Record Delivered with a JPG and Failed with a PNG | Store the outcome and private proof | Both returned HTTP 303. Stored proof used a random filename outside the document root. |
| Request a proof as the assigned Rider, Admin, another Rider, and a signed-out visitor | Allow authorised access only | Admin and assigned Rider received HTTP 200. The other Rider received HTTP 404. The visitor went to login. |
| Reassign a parcel while another transaction advances its status | Wait for the latest status and reject the assignment | The request waited and returned HTTP 409. The status remained Out for Delivery and no extra assignment history was written. |

## Database and retention checks

| Input or action | Expected result | Actual result |
| --- | --- | --- |
| Import the combined schema twice into an M1 database containing an account | Create parcel tables and preserve existing users | Both imports completed. The original account remained and both parcel tables were present. |
| Dry-run and apply retention with an expired and a recent delivery | Preserve data in dry-run; anonymise only the expired delivery during apply | One parcel was counted and anonymised. Recipient details, note, and proof were removed. Status history and the recent delivery were preserved. |
| Run retention again | Process no already-anonymised parcels | The second apply reported zero parcels anonymised. |

The assignment concurrency and retention checks were run separately from the automated module totals. See the [README](../README.md) for setup and test commands. This evidence covers the local integration environment.
