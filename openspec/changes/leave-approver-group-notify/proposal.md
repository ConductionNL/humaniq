# Leave requests reach the team's approver group

## Why

A team can name the group whose members approve its leave requests (`leave-approver-group-per-team`), and the server stamps the group's accounts on each request as `approverUserIds`. The members can decide a request, but nothing tells them one is waiting, and the "Team leave approval" page only lists requests of a manager.

## What changes

- The `leave-submitted` notification goes to the request's `approverUserIds` as well as to the manager and deputies. The requester is never a recipient and nobody is told twice. The HR group is still the fallback only when nobody else resolves.
- A menu entry, "Team leave approval (approver group)", lists the open requests whose `approverUserIds` contains the signed-in user, oldest first. The read rule already keeps requests of other teams out of the user's reach.

## Out of scope

- A change in a group's membership after a request was submitted (named on the parent change).
