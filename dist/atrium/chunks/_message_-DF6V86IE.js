import { t as e } from "./ImpexFlash-0zPnKlOX.js";
import { t } from "./ImpexState-C2BI291k.js";
import { S as n, g as r, p as i, w as a, y as o } from "./shared-_UUfUMm3.js";
import { AtriumDetails as s, AtriumIntegrationScreen as c, AtriumPageHeader as l, integrationData as u } from "@refactor-circus/atrium";
import { UAlert as d, UBadge as f, UButton as p, UCard as m, ULink as ee, UTextarea as h } from "@refactor-circus/atrium/ui";
import { Fragment as g, computed as _, createBlock as v, createCommentVNode as y, createElementBlock as b, createElementVNode as x, createTextVNode as S, createVNode as C, defineComponent as w, isRef as te, nextTick as T, normalizeClass as E, openBlock as D, ref as O, renderList as k, toDisplayString as A, unref as j, useModel as M, useTemplateRef as N, withCtx as P } from "vue";
import { useI18n as F } from "vue-i18n";
import { useRoute as I } from "vue-router";
// src/components/lineEditor.ts
function L(e) {
	return e.split(/\r\n|\n|\r/);
}
function R(e) {
	return e.join("\n");
}
function z(e, t) {
	return L(e.slice(0, Math.max(0, Math.min(t, e.length)))).length - 1;
}
function B(e, t) {
	return e.slice(0, Math.max(0, t)).reduce((e, t) => e + t.length + 1, 0);
}
function V(e, t, n = "") {
	let r = Math.max(-1, Math.min(t, e.length - 1)) + 1;
	return [
		...e.slice(0, r),
		n,
		...e.slice(r)
	];
}
function H(e, t) {
	if (t < 0 || t >= e.length) return [...e];
	let n = [...e.slice(0, t), ...e.slice(t + 1)];
	return n.length === 0 ? [""] : n;
}
function U(e, t, n) {
	let r = Math.max(0, Math.min(e.length - 1, t + n));
	if (t < 0 || t >= e.length || r === t) return [...e];
	let i = [...e], [a] = i.splice(t, 1);
	return i.splice(r, 0, a), i;
}
var W = 4e3;
function ne(e, t) {
	let n = 0;
	for (; n < e.length && n < t.length && e[n] === t[n];) n++;
	let r = 0;
	for (; r < e.length - n && r < t.length - n && e[e.length - 1 - r] === t[t.length - 1 - r];) r++;
	let i = (t, n, r) => e.slice(t, n).map((e, n) => ({
		kind: "same",
		text: e,
		before: t + n + 1,
		after: t + n + 1 + r
	})), a = G(e.slice(n, e.length - r), t.slice(n, t.length - r), n);
	return [
		...i(0, n, 0),
		...a,
		...i(e.length - r, e.length, t.length - e.length)
	];
}
function G(e, t, n) {
	let r = e.length, i = t.length, a = r + i;
	if (a === 0) return [];
	let o = () => [...e.map((e, t) => ({
		kind: "removed",
		text: e,
		before: n + t + 1,
		after: null
	})), ...t.map((e, t) => ({
		kind: "added",
		text: e,
		before: null,
		after: n + t + 1
	}))], s = /* @__PURE__ */ new Map([[1, 0]]), c = [], l = !1;
	for (let n = 0; n <= Math.min(a, W) && !l; n++) {
		c.push(new Map(s));
		for (let a = -n; a <= n; a += 2) {
			let o = a === -n || a !== n && (s.get(a - 1) ?? -1) < (s.get(a + 1) ?? -1) ? s.get(a + 1) ?? 0 : (s.get(a - 1) ?? 0) + 1, c = o - a;
			for (; o < r && c < i && e[o] === t[c];) o++, c++;
			if (s.set(a, o), o >= r && c >= i) {
				l = !0;
				break;
			}
		}
	}
	if (!l) return o();
	let u = [], d = r, f = i;
	for (let r = c.length - 1; r >= 0; r--) {
		let i = c[r], a = d - f, o = a === -r || a !== r && (i.get(a - 1) ?? -1) < (i.get(a + 1) ?? -1), s = o ? a + 1 : a - 1, l = i.get(s) ?? 0, p = l - s;
		for (; d > l && f > p;) d--, f--, u.push({
			kind: "same",
			text: e[d],
			before: n + d + 1,
			after: n + f + 1
		});
		r > 0 && (o ? (f--, u.push({
			kind: "added",
			text: t[f],
			before: null,
			after: n + f + 1
		})) : (d--, u.push({
			kind: "removed",
			text: e[d],
			before: n + d + 1,
			after: null
		})));
	}
	return u.reverse();
}
function re(e) {
	return {
		added: e.filter((e) => e.kind === "added").length,
		removed: e.filter((e) => e.kind === "removed").length
	};
}
function ie(e, t) {
	if (t === "json") try {
		return JSON.parse(e), { valid: !0 };
	} catch (e) {
		return {
			valid: !1,
			message: e instanceof Error ? e.message : String(e)
		};
	}
	if (t === "xml") {
		if (e.trim() === "") return {
			valid: !1,
			message: "The body is empty."
		};
		let t = new DOMParser().parseFromString(e, "application/xml").getElementsByTagName("parsererror")[0];
		return t === void 0 ? { valid: !0 } : {
			valid: !1,
			message: (t.textContent ?? "").trim() || "The XML is not well formed."
		};
	}
	return { valid: !0 };
}
// src/components/ImpexLineEditor.vue?vue&type=script&setup=true&lang.ts
var K = {
	class: "space-y-2",
	"data-testid": "impex-line-editor"
}, q = { class: "flex flex-wrap items-center gap-2" }, J = {
	class: "text-sm text-muted",
	"data-testid": "impex-line-editor-position"
}, Y = ["aria-label"], X = ["data-line", "onClick"], ae = /* @__PURE__ */ w({
	__name: "ImpexLineEditor",
	props: {
		modelValue: { required: !0 },
		modelModifiers: {}
	},
	emits: ["update:modelValue"],
	setup(e) {
		let t = M(e, "modelValue"), { t: n } = F(), r = N("editor"), i = O(0), a = _(() => L(t.value));
		function o(e) {
			let t = e.target;
			t instanceof HTMLTextAreaElement && (i.value = z(t.value, t.selectionStart ?? 0));
		}
		async function s(e, n) {
			t.value = R(e), i.value = Math.max(0, Math.min(n, e.length - 1)), await T();
			let a = r.value?.querySelector("textarea");
			if (a) {
				let t = B(e, i.value);
				a.focus(), a.setSelectionRange(t, t);
			}
		}
		function c() {
			return s(V(a.value, i.value), i.value + 1);
		}
		function l() {
			return s(H(a.value, i.value), i.value);
		}
		function u(e) {
			return s(U(a.value, i.value, e), i.value + e);
		}
		function d(e) {
			return s(a.value, e);
		}
		return (e, s) => {
			let f = p, m = h;
			return D(), b("div", K, [x("div", q, [
				x("span", J, A(j(n)("impex.replay.line_of", {
					line: j(i) + 1,
					count: j(a).length
				})), 1),
				C(f, {
					size: "xs",
					variant: "outline",
					icon: "i-lucide-plus",
					"data-testid": "impex-line-editor-insert",
					onClick: c
				}, {
					default: P(() => [S(A(j(n)("impex.replay.insert_line")), 1)]),
					_: 1
				}),
				C(f, {
					size: "xs",
					variant: "outline",
					icon: "i-lucide-trash-2",
					"data-testid": "impex-line-editor-delete",
					onClick: l
				}, {
					default: P(() => [S(A(j(n)("impex.replay.delete_line")), 1)]),
					_: 1
				}),
				C(f, {
					size: "xs",
					variant: "outline",
					icon: "i-lucide-arrow-up",
					disabled: j(i) === 0,
					"data-testid": "impex-line-editor-up",
					onClick: s[0] ||= (e) => u(-1)
				}, {
					default: P(() => [S(A(j(n)("impex.replay.move_up")), 1)]),
					_: 1
				}, 8, ["disabled"]),
				C(f, {
					size: "xs",
					variant: "outline",
					icon: "i-lucide-arrow-down",
					disabled: j(i) >= j(a).length - 1,
					"data-testid": "impex-line-editor-down",
					onClick: s[1] ||= (e) => u(1)
				}, {
					default: P(() => [S(A(j(n)("impex.replay.move_down")), 1)]),
					_: 1
				}, 8, ["disabled"])
			]), x("div", {
				ref_key: "editor",
				ref: r,
				class: "flex max-h-[32rem] overflow-auto rounded-md border border-default font-mono text-xs leading-5",
				onClickCapture: o,
				onKeyupCapture: o,
				onSelectCapture: o
			}, [x("ol", {
				class: "shrink-0 select-none border-r border-default bg-elevated/50 px-2 py-2 text-right text-muted",
				"data-testid": "impex-line-editor-gutter",
				"aria-label": j(n)("impex.replay.line_numbers")
			}, [(D(!0), b(g, null, k(j(a), (e, t) => (D(), b("li", {
				key: t,
				class: E(t === j(i) ? "font-semibold text-highlighted" : ""),
				"data-line": t + 1,
				onClick: (e) => d(t)
			}, A(t + 1), 11, X))), 128))], 8, Y), C(m, {
				modelValue: t.value,
				"onUpdate:modelValue": s[2] ||= (e) => t.value = e,
				rows: Math.max(j(a).length, 4),
				autoresize: "",
				variant: "none",
				class: "w-full",
				ui: { base: "font-mono text-xs leading-5 whitespace-pre resize-none py-2" },
				spellcheck: "false",
				wrap: "off",
				"aria-label": j(n)("impex.replay.editor"),
				"data-testid": "impex-line-editor-text"
			}, null, 8, [
				"modelValue",
				"rows",
				"aria-label"
			])], 544)]);
		};
	}
}), oe = {
	class: "space-y-4",
	"data-testid": "impex-message"
}, se = {
	key: 0,
	class: "space-y-4"
}, ce = { class: "font-mono" }, le = { class: "flex flex-wrap items-center justify-between gap-2" }, ue = { class: "font-medium" }, de = { class: "space-y-3" }, fe = {
	key: 3,
	class: "space-y-2",
	"data-testid": "impex-replay-diff"
}, pe = {
	class: "text-sm text-muted",
	"data-testid": "impex-replay-diff-summary"
}, me = { class: "max-h-[32rem] overflow-auto rounded-md border border-default font-mono text-xs leading-5" }, he = ["data-kind"], ge = { class: "w-10 shrink-0 select-none px-1 text-right text-muted" }, _e = { class: "w-10 shrink-0 select-none px-1 text-right text-muted" }, ve = { class: "w-4 shrink-0 select-none" }, ye = { class: "flex flex-wrap justify-end gap-2" }, be = { class: "font-medium" }, xe = { class: "space-y-1 text-sm" }, Se = { class: "text-muted" }, Ce = { class: "font-medium" }, we = { class: "overflow-x-auto text-xs" }, Te = { class: "font-medium" }, Ee = {
	class: "overflow-x-auto whitespace-pre-wrap text-xs",
	"data-testid": "impex-message-body"
}, De = {
	key: 0,
	class: "mt-2 text-sm text-muted"
}, Oe = { class: "font-medium" }, ke = { class: "overflow-x-auto text-xs" }, Z = /* @__PURE__ */ w({
	__name: "[message]",
	setup(h) {
		let { t: w } = F(), T = I(), M = _(() => String(T.params.message ?? "")), N = a(async (e) => u(await e.GET("/messages/{message}", { params: { path: { message: M.value } } })).data, M), R = a(async (e) => u(await e.GET("/messages/{message}/body", { params: { path: { message: M.value } } })).data, M), z = a(async (e) => u(await e.GET("/messages", { params: { query: { replayed_from: M.value } } })).data, M), B = n(), V = O("closed"), H = O(""), U = _(() => {
			let e = N.data.value?.signature_valid;
			return w(e === !0 ? "impex.message.verified" : e === !1 ? "impex.message.bad_signature" : "impex.message.unsigned");
		}), W = _(() => {
			let e = N.data.value;
			return e ? [
				{
					key: "when",
					label: w("impex.messages.when"),
					value: i(e.occurred_at)
				},
				{
					key: "transport",
					label: w("impex.messages.transport"),
					value: e.transport
				},
				{
					key: "status_code",
					label: w("impex.messages.status_code"),
					value: e.status_code
				},
				{
					key: "duration",
					label: w("impex.message.duration"),
					value: e.duration_ms === null ? null : w("impex.message.milliseconds", { count: e.duration_ms })
				},
				{
					key: "size",
					label: w("impex.message.size"),
					value: w("impex.message.bytes", { count: e.bytes })
				},
				{
					key: "signature",
					label: w("impex.message.signature"),
					value: U.value,
					testid: "impex-message-signature"
				},
				...e.run_id ? [{
					key: "run",
					label: w("impex.message.run"),
					wide: !0
				}] : [],
				...e.replayed_from_id ? [{
					key: "replay_of",
					label: w("impex.replay.replay_of"),
					value: e.replayed_from_id,
					href: r(e.replayed_from_id),
					mono: !0,
					testid: "impex-message-replay-of"
				}, {
					key: "body_edited",
					label: w("impex.replay.body_edited"),
					value: e.body_edited ? w("impex.replay.yes") : w("impex.replay.no")
				}] : []
			] : [];
		}), G = _(() => {
			let e = R.data.value;
			return !e || e.editable ? null : e.reason === "too_large" ? w("impex.replay.too_large", {
				bytes: e.bytes,
				max: e.editable_max_bytes
			}) : w(`impex.replay.reasons.${e.reason ?? "not_kept"}`);
		}), K = _(() => R.data.value?.body ?? ""), q = _(() => R.data.value?.syntax ?? "text"), J = _(() => ie(H.value, q.value)), Y = _(() => ne(L(K.value), L(H.value))), X = _(() => re(Y.value)), Z = _(() => H.value !== K.value), Q = _(() => new TextEncoder().encode(H.value).length > (R.data.value?.editable_max_bytes ?? Infinity));
		function $(e) {
			V.value = e;
		}
		function Ae() {
			B.reset(), H.value = K.value, V.value = "editing";
		}
		async function je(e) {
			let t = N.client;
			t && await B.run(async () => u(await t.POST("/messages/{message}/replay", {
				params: { path: { message: M.value } },
				body: e === void 0 ? {} : { body: e }
			})).data, async (e) => (V.value = "closed", await z.reload(), w("impex.replay.done", { id: e.id })));
		}
		return (n, a) => {
			let u = p, h = l, _ = d, T = f, O = m, F = ee, I = s, L = c;
			return D(), b("div", oe, [C(L, {
				"screen-key": "impex.message",
				record: j(M)
			}, {
				default: P(() => [C(t, {
					error: j(N).error.value,
					ready: j(N).data.value !== null
				}, {
					default: P(() => [j(N).data.value ? (D(), b("div", se, [
						C(h, { title: `${j(w)(`impex.directions.${j(N).data.value.direction}`)} · ${j(N).data.value.channel}` }, {
							meta: P(() => [x("p", ce, A(j(N).data.value.method) + " " + A(j(N).data.value.endpoint), 1)]),
							default: P(() => [j(R).data.value?.available ? (D(), b(g, { key: 0 }, [C(u, {
								variant: "outline",
								icon: "i-lucide-rotate-cw",
								loading: j(B).busy.value,
								"data-testid": "impex-message-retry",
								onClick: a[0] ||= (e) => je()
							}, {
								default: P(() => [S(A(j(w)("impex.replay.retry")), 1)]),
								_: 1
							}, 8, ["loading"]), j(R).data.value.editable ? (D(), v(u, {
								key: 0,
								variant: "outline",
								icon: "i-lucide-pencil",
								disabled: j(V) !== "closed",
								"data-testid": "impex-message-edit",
								onClick: Ae
							}, {
								default: P(() => [S(A(j(w)("impex.replay.edit")), 1)]),
								_: 1
							}, 8, ["disabled"])) : y("", !0)], 64)) : y("", !0)]),
							_: 1
						}, 8, ["title"]),
						C(e, { action: j(B) }, null, 8, ["action"]),
						j(G) ? (D(), v(_, {
							key: 0,
							color: "neutral",
							variant: "subtle",
							icon: "i-lucide-info",
							description: j(G),
							"data-testid": "impex-message-not-editable"
						}, null, 8, ["description"])) : y("", !0),
						j(V) === "closed" ? y("", !0) : (D(), v(O, {
							key: 1,
							"data-testid": "impex-replay-editor"
						}, {
							header: P(() => [x("div", le, [x("h2", ue, A(j(w)("impex.replay.edit_title")), 1), C(T, {
								color: j(J).valid ? "success" : "error",
								variant: "subtle",
								"data-testid": "impex-replay-syntax"
							}, {
								default: P(() => [S(A(j(J).valid ? j(w)("impex.replay.syntax_valid", { syntax: j(q).toUpperCase() }) : j(w)("impex.replay.syntax_invalid", { syntax: j(q).toUpperCase() })), 1)]),
								_: 1
							}, 8, ["color"])])]),
							footer: P(() => [x("div", ye, [C(u, {
								variant: "ghost",
								"data-testid": "impex-replay-cancel",
								onClick: a[2] ||= (e) => $("closed")
							}, {
								default: P(() => [S(A(j(w)("impex.common.cancel")), 1)]),
								_: 1
							}), j(V) === "editing" ? (D(), v(u, {
								key: 0,
								disabled: !j(J).valid || j(Q),
								"data-testid": "impex-replay-review",
								onClick: a[3] ||= (e) => $("reviewing")
							}, {
								default: P(() => [S(A(j(w)("impex.replay.review")), 1)]),
								_: 1
							}, 8, ["disabled"])) : (D(), b(g, { key: 1 }, [C(u, {
								variant: "outline",
								"data-testid": "impex-replay-back",
								onClick: a[4] ||= (e) => $("editing")
							}, {
								default: P(() => [S(A(j(w)("impex.replay.back")), 1)]),
								_: 1
							}), C(u, {
								icon: "i-lucide-send",
								disabled: !j(J).valid || j(Q),
								loading: j(B).busy.value,
								"data-testid": "impex-replay-send",
								onClick: a[5] ||= (e) => je(j(H))
							}, {
								default: P(() => [S(A(j(w)("impex.replay.send")), 1)]),
								_: 1
							}, 8, ["disabled", "loading"])], 64))])]),
							default: P(() => [x("div", de, [
								j(V) === "editing" ? (D(), v(ae, {
									key: 0,
									modelValue: j(H),
									"onUpdate:modelValue": a[1] ||= (e) => te(H) ? H.value = e : null
								}, null, 8, ["modelValue"])) : y("", !0),
								j(J).valid ? y("", !0) : (D(), v(_, {
									key: 1,
									color: "error",
									variant: "subtle",
									icon: "i-lucide-circle-alert",
									title: j(w)("impex.replay.syntax_invalid", { syntax: j(q).toUpperCase() }),
									description: j(J).message,
									"data-testid": "impex-replay-syntax-error"
								}, null, 8, ["title", "description"])),
								j(Q) ? (D(), v(_, {
									key: 2,
									color: "error",
									variant: "subtle",
									icon: "i-lucide-circle-alert",
									description: j(w)("impex.replay.too_large_edit", { max: j(R).data.value?.editable_max_bytes ?? 0 }),
									"data-testid": "impex-replay-over-limit"
								}, null, 8, ["description"])) : y("", !0),
								j(V) === "reviewing" ? (D(), b("div", fe, [x("p", pe, A(j(Z) ? j(w)("impex.replay.diff_summary", {
									added: j(X).added,
									removed: j(X).removed
								}) : j(w)("impex.replay.unchanged")), 1), x("div", me, [(D(!0), b(g, null, k(j(Y), (e, t) => (D(), b("div", {
									key: t,
									class: E(["flex whitespace-pre", e.kind === "added" ? "bg-success/10 text-success" : e.kind === "removed" ? "bg-error/10 text-error" : ""]),
									"data-kind": e.kind
								}, [
									x("span", ge, A(e.before ?? ""), 1),
									x("span", _e, A(e.after ?? ""), 1),
									x("span", ve, A(e.kind === "added" ? "+" : e.kind === "removed" ? "-" : " "), 1),
									x("span", null, A(e.text), 1)
								], 10, he))), 128))])])) : y("", !0)
							])]),
							_: 1
						})),
						C(O, null, {
							default: P(() => [C(I, {
								items: j(W),
								columns: 2,
								empty: j(w)("impex.common.none"),
								"data-testid": "impex-message-details"
							}, {
								run: P(() => [C(F, {
									to: j(o)(j(N).data.value.run_id ?? ""),
									class: "atrium-mono",
									"data-testid": "impex-message-run"
								}, {
									default: P(() => [S(A(j(N).data.value.run_id), 1)]),
									_: 1
								}, 8, ["to"])]),
								_: 1
							}, 8, ["items", "empty"])]),
							_: 1
						}),
						j(z).data.value?.length ? (D(), v(O, {
							key: 2,
							"data-testid": "impex-message-replays"
						}, {
							header: P(() => [x("h2", be, A(j(w)("impex.replay.replays")), 1)]),
							default: P(() => [x("ul", xe, [(D(!0), b(g, null, k(j(z).data.value, (e) => (D(), b("li", {
								key: e.id,
								class: "flex flex-wrap items-center gap-2"
							}, [
								C(F, {
									to: j(r)(e.id),
									class: "atrium-mono",
									"data-testid": `impex-message-replay-${e.id}`
								}, {
									default: P(() => [S(A(e.id), 1)]),
									_: 2
								}, 1032, ["to", "data-testid"]),
								x("span", Se, A(j(i)(e.occurred_at)), 1),
								e.body_edited ? (D(), v(T, {
									key: 0,
									color: "warning",
									variant: "subtle"
								}, {
									default: P(() => [S(A(j(w)("impex.replay.edited")), 1)]),
									_: 1
								})) : y("", !0),
								e.status_code === null ? y("", !0) : (D(), v(T, {
									key: 1,
									color: e.status_code >= 400 ? "error" : "success",
									variant: "subtle"
								}, {
									default: P(() => [S(A(e.status_code), 1)]),
									_: 2
								}, 1032, ["color"]))
							]))), 128))])]),
							_: 1
						})) : y("", !0),
						j(N).data.value.headers && Object.keys(j(N).data.value.headers).length ? (D(), v(O, { key: 3 }, {
							header: P(() => [x("h2", Ce, A(j(w)("impex.message.headers")), 1)]),
							default: P(() => [x("pre", we, A(JSON.stringify(j(N).data.value.headers, null, 2)), 1)]),
							_: 1
						})) : y("", !0),
						C(O, null, {
							header: P(() => [x("h2", Te, A(j(w)("impex.message.body")), 1)]),
							default: P(() => [x("pre", Ee, A(j(N).data.value.body_preview || j(w)("impex.message.empty_body")), 1), j(N).data.value.body_artifact_id ? (D(), b("p", De, A(j(w)("impex.message.body_on_disk", { id: j(N).data.value.body_artifact_id })), 1)) : y("", !0)]),
							_: 1
						}),
						j(N).data.value.error ? (D(), v(O, { key: 4 }, {
							header: P(() => [x("h2", Oe, A(j(w)("impex.run.error")), 1)]),
							default: P(() => [x("pre", ke, A(JSON.stringify(j(N).data.value.error, null, 2)), 1)]),
							_: 1
						})) : y("", !0)
					])) : y("", !0)]),
					_: 1
				}, 8, ["error", "ready"])]),
				_: 1
			}, 8, ["record"])]);
		};
	}
});
export { Z as default };
