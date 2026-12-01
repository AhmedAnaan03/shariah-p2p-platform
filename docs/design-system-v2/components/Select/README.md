# Select

A native `<select>` styled like Input, with a chevron; native for reliable keyboard, mobile and screen-reader behaviour.

**Consumer provides:** `label`, `options` (strings or `{value,label,disabled}`), `value`/`onChange` or `defaultValue`, optional `placeholder` (rendered as a disabled first option), `hint`, `error`.

**States:** default · hover · focus (same halo as Input) · placeholder · error · disabled.

```jsx
<Select label="Atoll" options={['Kaafu (Malé)', 'Addu', 'Gnaviyani']} defaultValue="Addu" />
```

- Use for 4–15 options. Fewer: segmented Tabs or radio. More: a searchable combobox (not in this system yet).
