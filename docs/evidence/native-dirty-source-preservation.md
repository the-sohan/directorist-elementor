# Bounded native typed-source preservation

This branch is stacked on fork PR2 (`test/elementor-native-graph-proof`, `407b760`). It contains three scoped repairs: native Saver delegation instead of lossy scoped-card reconstruction (`67311c4`); graph v2 node-located omissions for unmodeled source states while preserving private originals (`c4ce875`); and strict, registered-manifest-only one-sided native default comparison (`bb01774`).

Only widget `isInner=false`, recognized registered component `isLocked=false`, and empty object `interactions={}` may equal absence. Container `isInner`, both-present values, list/null/true/populated values, unknown identities/props and nested data remain strict. Comparator views never alter original source. Its file bytes already fence the native contract revision.

The paired AI tests and [evidence report](https://github.com/sovware/directorist-ai-pro/blob/d2b17820f6f4dd03c454c6b811f5bc04a7fe5813/docs/evidence/drafts/elementor-dirty-source-preservation.md) bind exact source/native dependencies and a deterministic sanitized36-entry archive. The supported `Model.toJSON` source seam passed33 checks. Final manually prepared PHP8.0/8.2 native runs passed293 comparator plus72 source-state checks per lane (730 total), with original RED controls retained. Hosted provider CI executes its existing static/lint commands, not these native fixtures or browser tests.

Warnings/notices and missing owned Pro Notes schema errors remain disclosed. Readonly native Elementor4.2.1/locally modified Pro4.0.4 packages do not certify pristine upstream distribution. Exact owned16-table cleanup and zero remaining fixture namespaces are recorded; no paid calls, main changes, shared options, global queue/cache cleanup, browser or HTTP server occurred.

P5-09 remains partial. Full dirty collection, utility-loop serialization, lifecycle/open-close fencing, native save/reopen and remaining task-contract gates require separate work. No merge or authoring certification is implied.
