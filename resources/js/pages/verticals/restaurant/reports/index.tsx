import { OperationalReportsPage, type OperationalReportProps } from '@/components/verticals/reports/operational-reports-page';

export default function RestaurantReports(props: OperationalReportProps) {
    return (
        <OperationalReportsPage {...props} contextualTour="restaurant" />
    );
}
