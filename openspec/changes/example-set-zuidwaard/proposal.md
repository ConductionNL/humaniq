## Why

workspace-demo's `business` setup shows Zuidwaard Installatietechniek, a fictitious installer of heat pumps and solar panels in the Zuiddrecht region. Its people, contracts, leave and certificates live in humaniq. OpenRegister ships the cast (openregister#11603).

## What changes

- `lib/Settings/example-sets/zuidwaard.json`, 47 objects: ten employees linked to their accounts, six organisation units with the field crew's minimum staffing, a contract each (an apprentice on a bbl contract, a technician on a fixed-term contract that ends soon), this year's holiday balances, five leave requests (two waiting, two approved, one turned down by the manager) and six certificates and courses. No BSN, no IBAN; days are offsets.
- `tests/Unit/Settings/ZuidwaardStaffTest.php`.

## Impact

Data only, no code.
