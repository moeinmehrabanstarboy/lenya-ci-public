import { cn } from "@/lib/utils"

type SkeletonVariant = "text" | "avatar" | "card" | "row"

type SkeletonProps = React.ComponentProps<"div"> & {
  variant?: SkeletonVariant
}

const skeletonVariants: Record<SkeletonVariant, string> = {
  text: "lenya-skeleton--text",
  avatar: "lenya-skeleton--avatar",
  card: "lenya-skeleton--card",
  row: "lenya-skeleton--row",
}

function Skeleton({ className, variant, ...props }: SkeletonProps) {
  return (
    <div
      data-slot="skeleton"
      data-variant={variant}
      aria-hidden="true"
      className={cn(
        "lenya-skeleton rounded-md",
        variant ? skeletonVariants[variant] : undefined,
        className
      )}
      {...props}
    />
  )
}

export { Skeleton }
