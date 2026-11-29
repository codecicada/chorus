# Security policy

**Do not report a security problem in a public issue.**

Use GitHub's private vulnerability reporting on this repository: *Security → Report a
vulnerability*. If you cannot use GitHub, email contact@codecicada.com.

A maintainer answers within 7 days. The maintainers fix the problem, then publish an advisory that
credits the reporter, unless the reporter asks to stay anonymous.

## Scope

Chorus lets AI agents act on a user's data. These problems are in scope:

- A tool that acts outside the signed-in user's permissions.
- A path, ID or argument that reaches data of another user.
- A way to call the MCP endpoint without signing in, or from an untrusted origin.
- A tool whose hints say read-only while it changes data.

## Supported versions

Chorus has no release yet. Until 1.0, only the newest release gets security fixes.
