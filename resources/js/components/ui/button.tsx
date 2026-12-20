import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

/*
  Nút theo UI Kit (design/ui-kit/components.css: .btn-*). Quy ước màu (rule giao-dien):
  - primary (cam): hành động chính, MỖI MÀN HÌNH 1 NÚT. "default" = primary để giữ API shadcn.
  - accent (màu đang chọn): hành động phụ, đi tiếp, lọc.
  - outline / soft / ghost: trung tính hoặc nhẹ. destructive / ghost-danger: nguy hiểm.
  Rê chuột: chỉ đậm lại (kit tự lo).
*/
const buttonVariants = cva("btn", {
  variants: {
    variant: {
      default: "btn-primary",
      primary: "btn-primary",
      accent: "btn-accent",
      secondary: "btn-soft",
      soft: "btn-soft",
      outline: "btn-outline",
      neutral: "",
      ghost: "btn-ghost",
      destructive: "btn-danger",
      "ghost-danger": "btn-ghost-danger",
      info: "btn-info",
      slate: "btn-slate",
      link: "btn-link",
    },
    size: {
      default: "",
      sm: "btn-sm",
      lg: "btn-lg",
      icon: "btn-icon",
      "icon-sm": "btn-icon btn-sm",
    },
  },
  defaultVariants: {
    variant: "default",
    size: "default",
  },
})

function Button({
  className,
  variant,
  size,
  asChild = false,
  ...props
}: React.ComponentProps<"button"> &
  VariantProps<typeof buttonVariants> & {
    asChild?: boolean
  }) {
  const Comp = asChild ? Slot : "button"

  return (
    <Comp
      data-slot="button"
      className={cn(buttonVariants({ variant, size }), className)}
      {...props}
    />
  )
}

export { Button, buttonVariants }
