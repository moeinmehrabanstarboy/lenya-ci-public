import { OperationalReportsPage, type OperationalReportProps } from '@/components/verticals/reports/operational-reports-page';

export default function StoreReports(props: OperationalReportProps) {
    return (
        <OperationalReportsPage {...props} contextualTour="store-reports" />
    );
}
