import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

/*
  Nút theo UI Kit (design/ui-kit/components.css: .btn-*). Quy ước màu (rule giao-dien):
  - primary (xanh da trời, người dùng đổi được): hành động chính, MỖI MÀN HÌNH 1 NÚT. "default" = primary để giữ API shadcn.
  - accent (màu đang chọn): hành động phụ, đi tiếp, lọc.
  - success / ghost-success (xanh lá): duyệt, xác nhận, phục hồi. destructive / ghost-danger (đỏ): xoá, gỡ, khoá.
  - neutral (xám, viền nhẹ): Huỷ, Đóng, Quay lại. outline / soft / ghost: hành động phụ. Xuất file, tải file: default.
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
      success: "btn-success",
      "ghost-success": "btn-ghost-success",
      info: "btn-info",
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
      // có thao tác riêng thì không bao giờ gửi form đang chứa nó (nút Bộ lọc trong form Tạo lần chạy)
      {...(!asChild && props.onClick ? { type: "button" } : {})}
      {...props}
    />
  )
}

export { Button, buttonVariants }
