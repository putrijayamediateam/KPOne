export type InvoiceSalesReconciliation = {
    grossSen: number;
    discountsSen: number;
    surchargesSen: number;
    refundCreditsSen: number;
    panelAdjustmentsSen: number;
    netSen: number;
};
export type InsightRankingItem = {
    name: string;
    code?: string;
    unit?: string;
    salesSen: number;
    unitsSold?: number;
    patients: number;
    // DSP-4: the "OTC (no doctor)" Provider row; always shown last, never sorted among the doctors.
    fixed?: boolean;
};

export type InsightTimeMetric = {
    average: number;
    longest: number;
    longestAt: string | null;
    previousAverage: number;
    previousLongest: number;
    trend: { hour: number; minutes: number }[];
};

export type TodayInsightsReport = {
    date: string;
    generatedAt: string;
    sales: {
        totalSen: number;
        reconciliation: InvoiceSalesReconciliation;
        newSen: number;
        returningSen: number;
        patientCount: number;
        averagePerPatientSen: number;
        previousTotalSen: number;
        previousPatientCount: number;
        previousAveragePerPatientSen: number;
    };
    // Sales, salesTrend and rankings reach only people who may see sales (canSeeSales); others get the patient counts.
    salesTrend: { hour: number; salesSen: number }[];
    rankings: {
        services: InsightRankingItem[];
        medicines: InsightRankingItem[];
        packages: InsightRankingItem[];
        providers: InsightRankingItem[];
    };
    time: {
        inClinic: InsightTimeMetric;
        waiting: InsightTimeMetric;
        serving: InsightTimeMetric;
    };
};

export type RangeInsightRow = {
    name: string;
    salesSen?: number;
    amountSen?: number;
    unitsSold?: number;
    patients?: number;
    billedSen?: number;
    approvedSen?: number;
    rejectedSen?: number;
    claimAmountSen?: number;
    acceptedClaimSen?: number;
    remittedClaimSen?: number;
    outstandingClaimSen?: number;
};

export type ReceiptRow = {
    date: string;
    methodCode: string;
    method: string;
    receiptsSen: number;
    reversedSen: number;
    netSen: number;
};

export type InsightsRangeReport =
    | {
          kind: 'sales';
          summary: {
              totalSen: number;
              reconciliation: InvoiceSalesReconciliation;
              newSen: number;
              returningSen: number;
              patients: number;
              perPatientSen: number;
              previousTotalSen: number;
              previousPatients: number;
              previousPerPatientSen: number;
          };
          dailyTrend: { date: string; salesSen: number; patients: number }[];
          services: RangeInsightRow[];
          medicines: RangeInsightRow[];
          packages: RangeInsightRow[];
          providers: RangeInsightRow[];
          rankingTruncated: {
              services: boolean;
              medicines: boolean;
              packages: boolean;
              providers: boolean;
          };
      }
    | {
          kind: 'in-clinic';
          time: Record<
              'inClinic' | 'waiting' | 'serving',
              {
                  average: number;
                  longest: number;
                  longestAt: string | null;
                  trend: { date: string; minutes: number }[];
                  previousAverage: number;
                  previousLongest: number;
                  previousLongestAt: string | null;
                  previousTrend: { date: string; minutes: number }[];
              }
          >;
          dailyVisits: { date: string; patients: number }[];
          hourlyPatients: { hour: number; patients: number }[];
          priority: { urgent: number; normal: number };
          doctorOccupancy: Record<number, Record<number, number>>;
      }
    | {
          kind: 'payments';
          dailyReceipts: ReceiptRow[];
          summary: {
              selfPaySalesSen: number;
              panelSalesSen: number;
              receivedSen: number;
              outstandingSen: number;
              outstandingInvoices: number;
              panelClaimPacksSen: number;
              panelClaimsAcceptedSen: number;
              panelRemittancesReceivedSen: number;
              panelClaimsOutstandingSen: number;
          };
          paymentMethods: RangeInsightRow[];
          panels: RangeInsightRow[];
          panelClaims: RangeInsightRow[];
      }
    | {
          kind: 'inventory';
          summary: {
              lowStockItems: number;
              expiringBatchesNext30Days: number;
              wastageUnits: number;
              treatmentWasteUnits: number;
              inventoryValueAvailable: boolean;
              costOfInventorySoldAvailable: boolean;
          };
          // Only for people who may see sales.
          medicineSales?: RangeInsightRow[];
          // Only for people who may see stock cost.
          cost: {
              valueSen: number;
              usedSen: number | null;
              uncostedItems: number;
          } | null;
      }
    | {
          kind: 'patients';
          summary: {
              patients: number;
              visits: number;
              appointmentsAvailable: boolean;
          };
          age: Record<string, number>;
          gender: Record<string, number>;
          // Age band, then sex (male, female, other/unknown): counts for the age and gender pyramid.
          ageByGender: Record<string, Record<string, number>>;
          visitFrequency: Record<string, number>;
          walkInVsAppointment: null;
      };

export type InsightsRangeFilters = {
    section: InsightsRangeReport['kind'];
    branch: string;
    from: string;
    to: string;
    doctor: number | null;
};
